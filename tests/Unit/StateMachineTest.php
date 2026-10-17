<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCatalogItem;
use App\Services\ServiceCatalogValidator;
use App\Services\TicketStateMachine;
use DateTimeImmutable;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test-Suite für Meilenstein 2:
 * - Rollenbasierte ITIL TicketStateMachine & Pflichtfelder (Lösungstext bei Schließung)
 * - TicketStatus SLA-Pause-Regeln
 * - ServiceCatalogValidator (JSON-Schema-Validierung für Service Requests)
 */
final class StateMachineTest
{
    private TicketStateMachine $stateMachine;
    private ServiceCatalogValidator $catalogValidator;
    private int $assertions = 0;

    public function __construct()
    {
        $this->stateMachine     = new TicketStateMachine();
        $this->catalogValidator = new ServiceCatalogValidator();
    }

    public function runAll(): void
    {
        $this->testSlaPauseFlagOnTicketStatusEnum();
        $this->testAgentCanTransitionThroughStandardItilLifecycle();
        $this->testResolutionSummaryIsRequiredWhenResolvingOrClosing();
        $this->testPendingStatusRequiresCommentReason();
        $this->testRequesterOnlyHasCustomerSpecificTransitions();
        $this->testRevisorAndApproverCannotTransitionTickets();
        $this->testClosedStatusIsTerminal();
        $this->testServiceCatalogJsonSchemaValidation();

        echo "[OK] StateMachineTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testSlaPauseFlagOnTicketStatusEnum(): void
    {
        $this->assertTrue(TicketStatus::PENDING_CUSTOMER->pausesSla(), 'PENDING_CUSTOMER muss SLA pausieren');
        $this->assertTrue(TicketStatus::PENDING_VENDOR->pausesSla(), 'PENDING_VENDOR muss SLA pausieren');
        $this->assertFalse(TicketStatus::NEW->pausesSla(), 'NEW darf SLA nicht pausieren');
        $this->assertFalse(TicketStatus::IN_PROGRESS->pausesSla(), 'IN_PROGRESS darf SLA nicht pausieren');
        $this->assertFalse(TicketStatus::RESOLVED->pausesSla(), 'RESOLVED darf SLA nicht pausieren');
    }

    private function testAgentCanTransitionThroughStandardItilLifecycle(): void
    {
        $this->assertTrue(
            $this->stateMachine->canTransition(TicketStatus::NEW, TicketStatus::IN_PROGRESS, UserRole::AGENT),
            'Agent darf von NEW nach IN_PROGRESS wechseln'
        );

        $this->stateMachine->assertTransitionAllowed(
            from:              TicketStatus::IN_PROGRESS,
            to:                TicketStatus::RESOLVED,
            role:              UserRole::AGENT,
            resolutionSummary: 'Firewall-Regel auf Cluster fw-prod-01 aktualisiert und Verbindung erfolgreich getestet.',
        );
        $this->assertions++;
    }

    private function testResolutionSummaryIsRequiredWhenResolvingOrClosing(): void
    {
        $thrown = false;
        try {
            $this->stateMachine->assertTransitionAllowed(
                from:              TicketStatus::IN_PROGRESS,
                to:                TicketStatus::RESOLVED,
                role:              UserRole::AGENT,
                resolutionSummary: 'Zu kurz',
            );
        } catch (InvalidStateTransitionException) {
            $thrown = true;
        }

        $this->assertTrue($thrown, 'Übergang auf RESOLVED ohne ausreichenden Lösungstext muss InvalidStateTransitionException werfen');
    }

    private function testPendingStatusRequiresCommentReason(): void
    {
        $thrown = false;
        try {
            $this->stateMachine->assertTransitionAllowed(
                from:    TicketStatus::IN_PROGRESS,
                to:      TicketStatus::PENDING_CUSTOMER,
                role:    UserRole::AGENT,
                comment: '   ',
            );
        } catch (InvalidStateTransitionException) {
            $thrown = true;
        }

        $this->assertTrue($thrown, 'Übergang auf PENDING_CUSTOMER ohne Rückfrage-Kommentar muss fehlschlagen');

        $this->stateMachine->assertTransitionAllowed(
            from:    TicketStatus::IN_PROGRESS,
            to:      TicketStatus::PENDING_CUSTOMER,
            role:    UserRole::AGENT,
            comment: 'Bitte Screenshot der Fehlermeldung zusenden.',
        );
        $this->assertions++;
    }

    private function testRequesterOnlyHasCustomerSpecificTransitions(): void
    {
        $this->assertFalse(
            $this->stateMachine->canTransition(TicketStatus::NEW, TicketStatus::IN_PROGRESS, UserRole::REQUESTER),
            'Requester darf Ticket nicht selbst in Bearbeitung nehmen'
        );

        $this->assertTrue(
            $this->stateMachine->canTransition(TicketStatus::PENDING_CUSTOMER, TicketStatus::IN_PROGRESS, UserRole::REQUESTER),
            'Requester darf aus PENDING_CUSTOMER durch Rückmeldung nach IN_PROGRESS wechseln'
        );

        $this->assertTrue(
            $this->stateMachine->canTransition(TicketStatus::RESOLVED, TicketStatus::CLOSED, UserRole::REQUESTER),
            'Requester darf Lösung bestätigen (RESOLVED -> CLOSED)'
        );
    }

    private function testRevisorAndApproverCannotTransitionTickets(): void
    {
        foreach (TicketStatus::cases() as $from) {
            $this->assertTrue(
                $this->stateMachine->allowedNextStatuses($from, UserRole::REVISOR) === [],
                'Revisor darf keinerlei Statusübergänge ausführen'
            );
            $this->assertTrue(
                $this->stateMachine->allowedNextStatuses($from, UserRole::APPROVER) === [],
                'Approver darf keine operativen Ticket-Statusübergänge ausführen'
            );
        }
    }

    private function testClosedStatusIsTerminal(): void
    {
        $this->assertTrue(
            $this->stateMachine->allowedNextStatuses(TicketStatus::CLOSED, UserRole::ADMIN) === [],
            'CLOSED ist ein finaler ITIL-Status ohne Folgeübergänge'
        );
    }

    private function testServiceCatalogJsonSchemaValidation(): void
    {
        $now = new DateTimeImmutable('2026-10-17 02:00:00');
        $catalogItem = new ServiceCatalogItem(
            id:              1,
            slug:            'vpn-access',
            name:            'VPN-Fernzugriff',
            category:        'Netzwerk',
            description:     'VPN Test',
            formSchema:      [
                ['name' => 'cost_center', 'label' => 'Kostenstelle', 'type' => 'text', 'required' => true],
                ['name' => 'valid_from', 'label' => 'Gültig ab', 'type' => 'date', 'required' => true],
                ['name' => 'zone', 'label' => 'Zielzone', 'type' => 'select', 'required' => true, 'options' => ['Office', 'Prod']],
            ],
            defaultImpact:   Impact::MEDIUM,
            defaultUrgency:  Urgency::MEDIUM,
            defaultPriority: Priority::P3_MEDIUM,
            requiresApproval: true,
            isActive:        true,
            createdAt:       $now,
            updatedAt:       $now,
        );

        $normalized = $this->catalogValidator->validateAndNormalize($catalogItem, [
            'cost_center' => ' KST-100 ',
            'valid_from'  => '2026-11-01',
            'zone'        => 'Office',
        ]);

        $this->assertTrue($normalized['cost_center'] === 'KST-100', 'Kostenstelle muss getrimmt übernommen werden');
        $this->assertTrue($normalized['valid_from'] === '2026-11-01', 'Datum muss validiert übernommen werden');

        $invalidThrown = false;
        try {
            $this->catalogValidator->validateAndNormalize($catalogItem, [
                'cost_center' => 'KST-100',
                'valid_from'  => 'kein-datum',
                'zone'        => 'UnbekannteZone',
            ]);
        } catch (ValidationException) {
            $invalidThrown = true;
        }

        $this->assertTrue($invalidThrown, 'Ungültiges Datum oder ungültige Select-Option muss ValidationException werfen');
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
        $this->assertTrue(!$condition, $message);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new StateMachineTest())->runAll();
}
