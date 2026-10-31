<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\TicketStateMachineConfigDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\StateMachineMode;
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
        $this->testCustomFlexibleStateMachineAllowsNewToPendingCustomerForAdmin();
        $this->testCustomStateMachineOptionalMandatoryFields();
        $this->testSaveAndResetConfigurationInDatabase();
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

    private function testCustomFlexibleStateMachineAllowsNewToPendingCustomerForAdmin(): void
    {
        // Im strikten ITIL-Modus ist NEW -> PENDING_CUSTOMER nicht erlaubt
        $this->assertFalse(
            $this->stateMachine->canTransition(TicketStatus::NEW, TicketStatus::PENDING_CUSTOMER, UserRole::ADMIN),
            'Im strikten ITIL-Modus darf NEW -> PENDING_CUSTOMER nicht erlaubt sein'
        );

        // Im individuellen Modus (Praxis/KMU-Preset) ist NEW -> PENDING_CUSTOMER für Admin und Agent erlaubt
        $customConfig = new TicketStateMachineConfigDto(
            mode:                     StateMachineMode::CUSTOM,
            staffTransitions:         TicketStateMachine::getFlexibleDefaultStaffTransitions(),
            requesterTransitions:     TicketStateMachine::getFlexibleDefaultRequesterTransitions(),
            requireResolutionSummary: true,
            requirePendingComment:    true,
            requireReopenComment:     true,
        );
        $customMachine = new TicketStateMachine(explicitConfig: $customConfig);

        $this->assertTrue(
            $customMachine->canTransition(TicketStatus::NEW, TicketStatus::PENDING_CUSTOMER, UserRole::ADMIN),
            'Im individuellen Praxis-Modus darf Admin direkt von NEW nach PENDING_CUSTOMER wechseln'
        );
        $this->assertTrue(
            $customMachine->canTransition(TicketStatus::NEW, TicketStatus::PENDING_VENDOR, UserRole::AGENT),
            'Im individuellen Praxis-Modus darf Agent direkt von NEW nach PENDING_VENDOR wechseln'
        );
        $this->assertTrue(
            $customMachine->canTransition(TicketStatus::CLOSED, TicketStatus::IN_PROGRESS, UserRole::ADMIN),
            'Im individuellen Praxis-Modus darf Admin ein geschlossenes Ticket wieder öffnen'
        );

        // Revisor bleibt auch im individuellen Modus zwingend schreibgeschützt
        $this->assertTrue(
            $customMachine->allowedNextStatuses(TicketStatus::NEW, UserRole::REVISOR) === [],
            'Revisor muss auch im individuellen Modus schreibgeschützt bleiben'
        );

        $customMachine->assertTransitionAllowed(
            from:    TicketStatus::NEW,
            to:      TicketStatus::PENDING_CUSTOMER,
            role:    UserRole::ADMIN,
            comment: 'Rückfrage per E-Mail an den Kunden gesendet.',
        );
        $this->assertions++;
    }

    private function testCustomStateMachineOptionalMandatoryFields(): void
    {
        $relaxedConfig = new TicketStateMachineConfigDto(
            mode:                     StateMachineMode::CUSTOM,
            staffTransitions:         TicketStateMachine::getFlexibleDefaultStaffTransitions(),
            requesterTransitions:     TicketStateMachine::getFlexibleDefaultRequesterTransitions(),
            requireResolutionSummary: false,
            requirePendingComment:    false,
            requireReopenComment:     false,
        );
        $relaxedMachine = new TicketStateMachine(explicitConfig: $relaxedConfig);

        // Darf ohne Lösungstext auf RESOLVED und ohne Kommentar auf PENDING_CUSTOMER wechseln
        $relaxedMachine->assertTransitionAllowed(
            from:    TicketStatus::NEW,
            to:      TicketStatus::PENDING_CUSTOMER,
            role:    UserRole::ADMIN,
            comment: '',
        );
        $relaxedMachine->assertTransitionAllowed(
            from:              TicketStatus::NEW,
            to:                TicketStatus::CLOSED,
            role:              UserRole::ADMIN,
            resolutionSummary: '',
        );
        $this->assertions += 2;
    }

    private function testSaveAndResetConfigurationInDatabase(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            return;
        }

        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec("
            CREATE TABLE system_settings (
                setting_key VARCHAR(120) PRIMARY KEY,
                setting_value TEXT NULL,
                created_at TIMESTAMP NULL,
                updated_at TIMESTAMP NULL
            );
            CREATE TABLE audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                actor_user_id INT NULL,
                entity_type VARCHAR(50) NOT NULL,
                entity_id INT NOT NULL,
                action VARCHAR(50) NOT NULL,
                old_values TEXT NULL,
                new_values TEXT NULL,
                ip_address VARCHAR(45) NULL,
                user_agent VARCHAR(255) NULL,
                created_at TIMESTAMP NOT NULL
            );
        ");

        $machine = new TicketStateMachine($pdo);
        $initial = $machine->getConfiguration();
        $this->assertTrue($initial->mode === StateMachineMode::ITIL, 'Initialer Modus ohne DB-Werte muss ITIL sein');

        $customDto = new TicketStateMachineConfigDto(
            mode:                     StateMachineMode::CUSTOM,
            staffTransitions:         TicketStateMachine::getFlexibleDefaultStaffTransitions(),
            requesterTransitions:     TicketStateMachine::getFlexibleDefaultRequesterTransitions(),
            requireResolutionSummary: true,
            requirePendingComment:    true,
            requireReopenComment:     false,
        );

        $machine->saveConfiguration($customDto, actorUserId: 1, ipAddress: '127.0.0.1', userAgent: 'UnitTest');

        $loaded = $machine->getConfiguration();
        $this->assertTrue($loaded->mode === StateMachineMode::CUSTOM, 'Gespeicherter Modus muss CUSTOM sein');
        $this->assertTrue(
            $machine->canTransition(TicketStatus::NEW, TicketStatus::PENDING_CUSTOMER, UserRole::ADMIN),
            'Nach Speichern von CUSTOM (Flexibel) muss NEW -> PENDING_CUSTOMER erlaubt sein'
        );
        $this->assertFalse($loaded->requireReopenComment, 'requireReopenComment muss als false geladen werden');

        $machine->resetToItilDefaults(actorUserId: 1, ipAddress: '127.0.0.1', userAgent: 'UnitTest');
        $resetConfig = $machine->getConfiguration();
        $this->assertTrue($resetConfig->mode === StateMachineMode::ITIL, 'Nach Reset muss Modus wieder ITIL sein');
        $this->assertFalse(
            $machine->canTransition(TicketStatus::NEW, TicketStatus::PENDING_CUSTOMER, UserRole::ADMIN),
            'Nach Reset auf ITIL darf NEW -> PENDING_CUSTOMER nicht mehr erlaubt sein'
        );

        $auditCount = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'ticket_state_machine_updated'")->fetchColumn();
        $this->assertTrue($auditCount === 2, 'Beide Konfigurationsänderungen müssen im Audit-Log protokolliert sein');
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
