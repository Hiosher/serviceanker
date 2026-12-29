<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\Macro\CreateCannedResponseDto;
use App\DTOs\Macro\CreateTicketMacroDto;
use App\DTOs\Macro\ExecuteMacroDto;
use App\DTOs\Macro\MacroActionDefinitionDto;
use App\DTOs\Macro\UpdateCannedResponseDto;
use App\DTOs\Macro\UpdateTicketMacroDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\Impact;
use App\Enums\MacroActionType;
use App\Enums\Priority;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\ValidationException;
use App\Models\CannedResponse;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketEmail;
use App\Models\TicketMacro;
use App\Models\TicketMacroAction;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CannedResponseRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketEmailRepository;
use App\Repositories\TicketMacroRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\CannedResponseService;
use App\Services\MacroExecutionService;
use App\Services\ModuleManagementService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use App\Services\TicketStateMachine;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockCannedMacroPdo')) {
    final class MockCannedMacroPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;
        /** @var list<callable> */
        private array $onRollbackCallbacks = [];

        public function __construct() {}

        public function registerRollbackCallback(callable $cb): void
        {
            $this->onRollbackCallbacks[] = $cb;
        }

        public function beginTransaction(): bool
        {
            $this->beginTransactionCalls++;
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->commitCalls++;
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->rollBackCalls++;
            $this->inTx = false;
            foreach ($this->onRollbackCallbacks as $cb) {
                $cb();
            }
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return '1';
        }
    }
}

final class CannedResponsesAndMacrosTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeImmutable $now;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        $this->now = new DateTimeImmutable('2026-10-31 10:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    public function run(): void
    {
        echo "=== F-032: Canned Responses & 1-Klick-Aktions-Makros Unit Tests ===\n";

        $this->testEnumsAndMigrations();
        $this->testModelsAndDtos();
        $this->testPlaceholderInterpolationAndXssProtection();
        $this->testPlaceholderAliasesFallbacksAndSeederConsistency();
        $this->testCannedResponseCrudAndRbacScopes();
        $this->testMacroCrudAndMultiStepExecution();
        $this->testMacroAtomicRollbackOnValidationOrStateFailure();
        $this->testModuleDisabledBlocksOperationsAndHidesItems();
        $this->testTicketShowViewRendersWithCannedResponsesAndMacros();
        $this->testAdminMacroViewRendersPlaceholderPicker();

        echo "[OK] CannedResponsesAndMacrosTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testTicketShowViewRendersWithCannedResponsesAndMacros(): void
    {
        require_once $this->rootDir . '/app/Core/View.php';

        $previousSession = $_SESSION ?? [];
        $_SESSION = [
            'user_id'     => 1,
            'role_slug'   => 'admin',
            'permissions' => ['macro.use', 'canned_response.use', 'ticket.assign'],
        ];

        $ticket = $this->createDummyTicket(
            id: 23,
            ticketNumber: 'INC#2026-10-31-0023',
            title: 'Test-Ticket 23',
            requesterName: 'Max Mustermann',
            requesterEmail: 'max@example.org'
        );
        $catalogItem = null;
        $comments = [];
        $attachments = [];
        $allowedNextStatuses = [TicketStatus::IN_PROGRESS];
        $assignableStaff = [$this->createDummyUser(3, UserRole::AGENT, 'Anna', 'Bearbeiterin', 'agent@serviceanker.local')];
        $currentRole = UserRole::ADMIN;
        $serviceCenters = [];
        $slaMetrics = null;
        $slaPauses = [];
        $subtasks = [];
        $approvals = [];
        $workflowSteps = [];
        $isWorkflowBlocked = false;
        $childTickets = [];
        $initialInboundEmail = null;
        $threadEmails = [];
        $emailsByCommentId = [];
        $cannedResponses = [
            (new CannedResponse(
                id: 1,
                serviceCenterId: 1,
                category: 'Allgemein',
                title: 'Rückfrage Logdateien',
                shortcut: '/asklogs',
                content: 'Hallo {{requester.first_name}}',
                isActive: true,
                createdByUserId: 1,
                createdAt: $this->now,
                updatedAt: $this->now,
            ))->toArray('Hallo Max'),
        ];
        $availableMacros = [
            new TicketMacro(
                id: 1,
                serviceCenterId: 1,
                name: 'Übernahme & In Bearbeitung',
                description: 'Übernimmt das Ticket',
                isActive: true,
                createdByUserId: 1,
                createdAt: $this->now,
                updatedAt: $this->now,
                actions: [
                    new TicketMacroAction(1, 1, MacroActionType::SET_STATUS, ['status' => 'in_progress'], 1),
                ],
            ),
        ];

        $level = ob_get_level();
        ob_start();
        $error = null;
        try {
            require $this->rootDir . '/views/tickets/show.php';
        } catch (\Throwable $e) {
            $error = $e;
        }
        $html = (string) ob_get_clean();
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        $_SESSION = $previousSession;

        $this->assertTrue($error === null, 'views/tickets/show.php rendert ohne Fehler: ' . ($error?->getMessage() ?? ''));
        $this->assertTrue(str_contains($html, '+ Textbaustein einfügen...'), 'Textbaustein-Auswahl wird in show.php gerendert');
        $this->assertTrue(str_contains($html, 'Rückfrage Logdateien (/asklogs)'), 'Textbaustein mit Shortcut wird ohne Doppel-Slash gerendert');
        $this->assertTrue(str_contains($html, 'Übernahme &amp; In Bearbeitung (1 Schritt)'), '1-Klick-Makro wird in Sticky Action Bar gerendert');
        $this->assertTrue(str_contains($html, 'data-canned-responses='), 'Textbaustein-Daten werden per data-Attribut bereitgestellt');
        $ticketsJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/tickets.js');
        $this->assertTrue(str_contains($ticketsJs, 'attachSlashCommandAutocomplete'), 'Slash-Command Autocomplete ist im ES6-Modul tickets.js hinterlegt');
    }

    private function testEnumsAndMigrations(): void
    {
        $module = SystemModule::CANNED_RESPONSES_MACROS;
        $this->assertSame('canned_responses_macros', $module->value, 'SystemModule::CANNED_RESPONSES_MACROS value');
        $this->assertSame('module.canned_responses_macros.enabled', $module->settingKey(), 'SystemModule settingKey');
        $this->assertSame('MODULE_CANNED_RESPONSES_MACROS_ENABLED', $module->envKey(), 'SystemModule envKey');
        $this->assertTrue($module->label() !== '', 'SystemModule label nicht leer');
        $this->assertTrue($module->description() !== '', 'SystemModule description nicht leer');

        // MacroActionType Enum
        $this->assertSame(7, count(MacroActionType::cases()), 'MacroActionType hat 7 Fälle');
        $this->assertSame('set_status', MacroActionType::SET_STATUS->value, 'SET_STATUS');
        $this->assertSame('assign_user', MacroActionType::ASSIGN_USER->value, 'ASSIGN_USER');
        $this->assertSame('set_priority', MacroActionType::SET_PRIORITY->value, 'SET_PRIORITY');
        $this->assertSame('add_comment', MacroActionType::ADD_COMMENT->value, 'ADD_COMMENT');
        $this->assertSame('send_email', MacroActionType::SEND_EMAIL->value, 'SEND_EMAIL');
        $this->assertSame('transfer_service_center', MacroActionType::TRANSFER_SERVICE_CENTER->value, 'TRANSFER_SERVICE_CENTER');
        $this->assertSame('set_follow_up', MacroActionType::SET_FOLLOW_UP->value, 'SET_FOLLOW_UP');

        // Migrations-Dateien prüfen
        $paths = [
            $this->rootDir . '/database/migrations/042_create_canned_responses_and_macros.sql',
            $this->rootDir . '/database/migrations/mysql/042_create_canned_responses_and_macros.sql',
            $this->rootDir . '/database/migrations/pgsql/042_create_canned_responses_and_macros.sql',
            $this->rootDir . '/database/migrations/sqlsrv/042_create_canned_responses_and_macros.sql',
        ];
        foreach ($paths as $path) {
            $this->assertTrue(file_exists($path), "Migrationsdatei existiert: {$path}");
            $sql = (string) file_get_contents($path);
            $this->assertTrue(str_contains($sql, 'canned_responses'), "canned_responses in {$path}");
            $this->assertTrue(str_contains($sql, 'ticket_macros'), "ticket_macros in {$path}");
            $this->assertTrue(str_contains($sql, 'ticket_macro_actions'), "ticket_macro_actions in {$path}");
            $this->assertTrue(str_contains($sql, 'module.canned_responses_macros.enabled'), "module setting in {$path}");
            $this->assertTrue(str_contains($sql, 'canned_response.manage'), "RBAC permission in {$path}");
            $this->assertTrue(str_contains($sql, 'macro.use'), "RBAC macro.use in {$path}");
        }
    }

    private function testModelsAndDtos(): void
    {
        $cr = new CannedResponse(
            id: 12,
            serviceCenterId: 1,
            category: 'Netzwerk',
            title: 'VPN-Reset Anleitung',
            shortcut: '/vpnreset',
            content: 'Hallo {{requester.first_name}}',
            isActive: true,
            createdByUserId: 2,
            createdAt: $this->now,
            updatedAt: $this->now,
            serviceCenterName: 'IT-Service-Desk',
        );
        $this->assertSame(12, $cr->id, 'CannedResponse::id');
        $this->assertSame(1, $cr->serviceCenterId, 'CannedResponse::serviceCenterId');
        $this->assertSame('/vpnreset', $cr->shortcut, 'CannedResponse::shortcut');
        $this->assertFalse($cr->isGlobal(), 'CannedResponse ist an SC 1 gebunden');
        $crArray = $cr->toArray('Hallo Max');
        $this->assertSame('Hallo Max', $crArray['content'], 'CannedResponse::toArray interpolierter Inhalt');

        $action = new TicketMacroAction(
            id: 7,
            macroId: 3,
            actionType: MacroActionType::SET_STATUS,
            actionValue: ['status' => 'in_progress'],
            sortOrder: 1,
        );
        $this->assertSame(7, $action->id, 'TicketMacroAction::id');
        $this->assertSame(MacroActionType::SET_STATUS, $action->actionType, 'TicketMacroAction::actionType');
        $this->assertSame('in_progress', $action->actionValue['status'] ?? null, 'TicketMacroAction::actionValue');
        $this->assertTrue(str_contains($action->summary(), 'Status ->'), 'TicketMacroAction::summary');

        $macro = new TicketMacro(
            id: 3,
            serviceCenterId: null,
            name: 'Sofort-Übernahme',
            description: 'Übernimmt und startet Ticket',
            isActive: true,
            createdByUserId: 1,
            createdAt: $this->now,
            updatedAt: $this->now,
            actions: [$action],
        );
        $this->assertSame(3, $macro->id, 'TicketMacro::id');
        $this->assertTrue($macro->isGlobal(), 'TicketMacro ist global');
        $this->assertSame(1, count($macro->actions), 'TicketMacro hat 1 Aktion');
        $this->assertSame(1, count($macro->toArray()['actions']), 'TicketMacro::toArray enthält 1 Aktion');
    }

    private function testPlaceholderInterpolationAndXssProtection(): void
    {
        $env = $this->createTestEnvironment();
        /** @var CannedResponseService $cannedService */
        $cannedService = $env['cannedService'];
        /** @var Ticket $ticket */
        $ticket = $env['tickets'][100];
        /** @var User $agent */
        $agent = $env['users'][3];

        $template = "Guten Tag {{requester.first_name}} ({{requester.name}}, {{requester.email}}, Abt. {{requester.department}}),\n"
            . "Ihr Ticket {{ticket.number}} (#{{ticket.id}}: {{ticket.title}}) im Status {{ticket.status}} [{{ticket.priority}}] "
            . "wird im {{ticket.service_center}} von {{agent.name}} ({{agent.first_name}}, {{agent.email}}) am {{date.today}} bearbeitet.";

        $rendered = $cannedService->interpolate($template, $ticket, $agent);

        $this->assertTrue(
            str_contains($rendered, 'Guten Tag Max (Max Mustermann, max.mustermann@example.org, Abt. Buchhaltung)'),
            'Melder-Platzhalter aufgelöst'
        );
        $this->assertTrue(
            str_contains($rendered, 'IT-2026-0100 (#100: VPN-Verbindung bricht ab)'),
            'Ticket-Platzhalter aufgelöst'
        );
        $this->assertTrue(
            str_contains($rendered, 'im IT-Service-Desk von Anna Bearbeiterin (Anna, agent@serviceanker.local) am 31.10.2026'),
            'Agent-, Service-Center- und Datums-Platzhalter aufgelöst'
        );

        // XSS / HTML-Injection-Schutz & Single-Pass-Prüfung (keine rekursive Auflösung von Platzhaltern aus Ticketdaten)
        $maliciousTicket = $this->createDummyTicket(
            id: 999,
            ticketNumber: 'IT-2026-0999',
            title: 'Defekt <script>alert("xss")</script> {{requester.email}}',
            requesterName: '<b>Evil</b> <img src=x onerror=alert(1)> User',
            requesterEmail: 'evil@example.org'
        );

        $safeOutput = $cannedService->interpolate(
            'Melder: {{requester.name}} | Betreff: {{ticket.title}} | Unbekannt: {{unknown.token}}',
            $maliciousTicket,
            $agent
        );

        $this->assertFalse(str_contains($safeOutput, '<script>'), 'Keine Script-Tags in interpoliertem Text');
        $this->assertFalse(str_contains($safeOutput, 'alert("xss")'), 'Script-Inhalt vollständig entfernt');
        $this->assertFalse(str_contains($safeOutput, '<img'), 'Keine HTML-Img-Tags in interpoliertem Text');
        $this->assertTrue(str_contains($safeOutput, '{{requester.email}}'), 'Keine rekursive Interpolation von Platzhaltern aus Ticketdaten');
        $this->assertTrue(str_contains($safeOutput, '{{unknown.token}}'), 'Unbekannte Platzhalter bleiben unverändert erhalten');
    }

    private function testPlaceholderAliasesFallbacksAndSeederConsistency(): void
    {
        $env = $this->createTestEnvironment();
        /** @var CannedResponseService $cannedService */
        $cannedService = $env['cannedService'];
        /** @var MacroExecutionService $macroService */
        $macroService = $env['macroService'];
        /** @var Ticket $ticket */
        $ticket = $env['tickets'][100];
        /** @var User $agent */
        $agent = $env['users'][3];

        // 1. Abwärtskompatible Aliase (Unterstrich-Schreibweise & service_center.name) in Textbausteinen
        $aliasTpl = "Hallo {{requester_name}} ({{requester_first_name}}, {{requester_email}}, {{requester_department}}),\n"
            . "Ticket {{ticket_number}} (#{{ticket_id}}: {{ticket_title}}, {{service_center.name}} / {{service_center_name}})\n"
            . "Bearbeiter: {{agent_name}} ({{agent_first_name}}, {{agent_email}}) am {{date_today}}.";
        $aliasRendered = $cannedService->interpolate($aliasTpl, $ticket, $agent);

        $this->assertTrue(
            str_contains($aliasRendered, 'Hallo Max Mustermann (Max, max.mustermann@example.org, Buchhaltung)'),
            'Unterstrich-Aliase für Melder aufgelöst'
        );
        $this->assertTrue(
            str_contains($aliasRendered, 'Ticket IT-2026-0100 (#100: VPN-Verbindung bricht ab, IT-Service-Desk / IT-Service-Desk)'),
            'Unterstrich-Aliase und {{service_center.name}} für Ticket/Service-Center aufgelöst'
        );
        $this->assertTrue(
            str_contains($aliasRendered, 'Bearbeiter: Anna Bearbeiterin (Anna, agent@serviceanker.local) am 31.10.2026.'),
            'Unterstrich-Aliase für Bearbeiter und Datum aufgelöst'
        );

        // 2. Alias-Auflösung in Makro-Ausführung (z. B. Bestandsdatenbanken mit Seed-Platzhaltern)
        $legacyMacro = $macroService->createMacro(new CreateTicketMacroDto(
            serviceCenterId: 1,
            name: 'Legacy-Alias-Makro',
            description: 'Prüft Abwärtskompatibilität von {{requester_name}} und {{ticket_number}} in Makros',
            actions: [
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::ADD_COMMENT,
                    actionValue: [
                        'is_internal' => false,
                        'body'        => 'Hallo {{requester_name}}, Rückfrage zu {{ticket_number}} im {{service_center.name}} von {{agent_name}}.',
                    ],
                    sortOrder: 1,
                ),
            ],
            actorUserId: 1,
            actorRole: UserRole::ADMIN,
        ));
        $macroService->executeMacro(new ExecuteMacroDto(
            ticketId: 100,
            macroId: $legacyMacro->id,
            actorUserId: 3,
            actorRole: UserRole::AGENT,
        ));
        $latestComment = $env['comments'][100][array_key_last($env['comments'][100])]['body'] ?? '';
        $this->assertSame(
            'Hallo Max Mustermann, Rückfrage zu IT-2026-0100 im IT-Service-Desk von Anna Bearbeiterin.',
            $latestComment,
            'Makro-Kommentar löst auch Unterstrich- und service_center.name-Aliase vollständig auf'
        );

        // 3. Ohne Ticket-Kontext ($ticket === null) dürfen Ticket-/Melder-Platzhalter nicht zu "" geleert werden
        $withoutTicket = $cannedService->interpolate(
            'Hallo {{requester.name}}, zu Ticket {{ticket.number}} meldet sich {{agent.name}} am {{date.today}}.',
            null,
            $agent
        );
        $this->assertSame(
            'Hallo {{requester.name}}, zu Ticket {{ticket.number}} meldet sich Anna Bearbeiterin am 31.10.2026.',
            $withoutTicket,
            'Ohne Ticket-Kontext bleiben Ticket- und Melder-Platzhalter erhalten statt leer ersetzt zu werden'
        );

        // 4. Repository-Fallback bei leeren Ticket-Feldern (z. B. nach NULL-CONCAT oder fehlendem ServiceCenter-Namen)
        $env['users'][10] = $this->createDummyUser(10, UserRole::REQUESTER, 'Erika', 'Musterfrau', 'erika@example.org');
        $sparseTicket = new Ticket(
            id: 101,
            ticketNumber: 'IT-2026-0101',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: '   ',
            requesterDepartment: null,
            assignedAgentId: 3,
            assignedAgentName: null,
            masterTicketId: null,
            title: 'Fallback-Test',
            description: 'Test',
            category: 'Allgemein',
            status: TicketStatus::NEW,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $this->now,
            updatedAt: $this->now,
            isSlaExempt: true,
            serviceCenterId: 1,
            serviceCenterName: '',
            requesterEmail: null,
        );
        $fallbackRendered = $cannedService->interpolate(
            '{{requester.name}}|{{requester.first_name}}|{{requester.email}}|{{requester.department}}|{{ticket.service_center}}|{{agent.name}}|{{agent.email}}',
            $sparseTicket,
            null
        );
        $this->assertSame(
            'Erika Musterfrau|Erika|erika@example.org|IT|IT-Service-Desk|Anna Bearbeiterin|agent@serviceanker.local',
            $fallbackRendered,
            'Leere Ticket-Felder und fehlender Agent werden über User-/ServiceCenter-Repository sauber befüllt'
        );

        // 5. Lokalisierte Platzhalter-Beschreibungen in DE & EN
        $dePlaceholders = \App\Core\LocaleContext::runWithLocale('de', static fn(): array => $cannedService->getSupportedPlaceholders());
        $enPlaceholders = \App\Core\LocaleContext::runWithLocale('en', static fn(): array => $cannedService->getSupportedPlaceholders());
        $this->assertSame(15, count($dePlaceholders), 'DE bietet 15 unterstützte Platzhalter');
        $this->assertSame(15, count($enPlaceholders), 'EN bietet 15 unterstützte Platzhalter');
        $this->assertTrue(
            str_contains($dePlaceholders['{{ticket.service_center}}'] ?? '', 'Service-Center'),
            'DE Platzhalter-Beschreibung lokalisiert'
        );
        $this->assertTrue(
            str_contains($enPlaceholders['{{ticket.service_center}}'] ?? '', 'Service Center'),
            'EN Platzhalter-Beschreibung lokalisiert'
        );

        // 6. DatabaseSeeder nutzt kanonische Punkt-Platzhalter (keine veralteten Unterstrich-Tokens)
        $seederSql = (string) file_get_contents($this->rootDir . '/database/seeds/DatabaseSeeder.php');
        $this->assertFalse(str_contains($seederSql, '{{requester_name}}'), 'DatabaseSeeder enthält kein veraltetes {{requester_name}}');
        $this->assertFalse(str_contains($seederSql, '{{ticket_number}}'), 'DatabaseSeeder enthält kein veraltetes {{ticket_number}}');
        $this->assertFalse(str_contains($seederSql, '{{agent_name}}'), 'DatabaseSeeder enthält kein veraltetes {{agent_name}}');
        $this->assertTrue(str_contains($seederSql, '{{requester.name}}'), 'DatabaseSeeder verwendet kanonisches {{requester.name}}');
        $this->assertTrue(str_contains($seederSql, '{{ticket.number}}'), 'DatabaseSeeder verwendet kanonisches {{ticket.number}}');
        $this->assertTrue(str_contains($seederSql, '{{agent.name}}'), 'DatabaseSeeder verwendet kanonisches {{agent.name}}');
    }

    private function testAdminMacroViewRendersPlaceholderPicker(): void
    {
        require_once $this->rootDir . '/app/Core/View.php';
        $env = $this->createTestEnvironment();
        /** @var CannedResponseService $cannedService */
        $cannedService = $env['cannedService'];

        $previousSession = $_SESSION ?? [];
        $_SESSION = [
            'user_id'    => 1,
            'role_slug'  => 'admin',
            'base_role'  => 'admin',
            'csrf_token' => 'test-csrf',
        ];

        $macros = [];
        $cannedResponses = [];
        $serviceCenters = [];
        $assignableStaff = [];
        $actionTypes = MacroActionType::cases();
        $statuses = TicketStatus::cases();
        $impacts = Impact::cases();
        $urgencies = Urgency::cases();
        $placeholders = $cannedService->getSupportedPlaceholders();
        $editMacro = null;
        $selectedCenterId = null;
        $canManage = true;

        $level = ob_get_level();
        ob_start();
        $error = null;
        try {
            require $this->rootDir . '/views/admin/macros/index.php';
        } catch (\Throwable $e) {
            $error = $e;
        }
        $html = (string) ob_get_clean();
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        $_SESSION = $previousSession;

        $this->assertTrue($error === null, 'views/admin/macros/index.php rendert ohne Fehler: ' . ($error?->getMessage() ?? ''));
        $this->assertTrue(str_contains($html, 'data-macro-insert-placeholder="{{requester.name}}"'), 'Makro-Modal rendert klickbare Platzhalter-Einfügehilfe');
        $this->assertTrue(str_contains($html, 'data-macro-insert-placeholder="{{ticket.service_center}}"'), 'Makro-Modal enthält {{ticket.service_center}}');
    }

    private function testCannedResponseCrudAndRbacScopes(): void
    {
        $env = $this->createTestEnvironment();
        /** @var CannedResponseService $cannedService */
        $cannedService = $env['cannedService'];

        // 1. Agent besitzt keine Berechtigung zum Verwalten von Textbausteinen
        $agentBlocked = false;
        try {
            $cannedService->createCannedResponse(new CreateCannedResponseDto(
                serviceCenterId: 1,
                category: 'Allgemein',
                title: 'Agent Test',
                shortcut: '/agent1',
                content: 'Inhalt',
                actorUserId: 3,
                actorRole: UserRole::AGENT,
            ));
        } catch (AuthorizationException) {
            $agentBlocked = true;
        }
        $this->assertTrue($agentBlocked, 'Agent darf keine Textbausteine verwalten');

        // 2. Teamlead darf keine globalen Textbausteine (serviceCenterId = null) anlegen
        $teamleadGlobalBlocked = false;
        try {
            $cannedService->createCannedResponse(new CreateCannedResponseDto(
                serviceCenterId: null,
                category: 'Allgemein',
                title: 'Globaler Baustein',
                shortcut: '/glob1',
                content: 'Inhalt',
                actorUserId: 2,
                actorRole: UserRole::TEAMLEAD,
            ));
        } catch (AuthorizationException) {
            $teamleadGlobalBlocked = true;
        }
        $this->assertTrue($teamleadGlobalBlocked, 'Teamlead darf keine globalen Textbausteine erstellen');

        // 3. Teamlead darf keinen Textbaustein für ein fremdes Service-Center (ID 2) anlegen
        $teamleadForeignBlocked = false;
        try {
            $cannedService->createCannedResponse(new CreateCannedResponseDto(
                serviceCenterId: 2,
                category: 'FM',
                title: 'FM Baustein',
                shortcut: '/fm1',
                content: 'Inhalt',
                actorUserId: 2,
                actorRole: UserRole::TEAMLEAD,
            ));
        } catch (AuthorizationException) {
            $teamleadForeignBlocked = true;
        }
        $this->assertTrue($teamleadForeignBlocked, 'Teamlead darf keinen Baustein für fremdes Service-Center anlegen');

        // 4. Teamlead legt Textbaustein für sein eigenes Service-Center (ID 1) an
        $created = $cannedService->createCannedResponse(new CreateCannedResponseDto(
            serviceCenterId: 1,
            category: 'Rückfragen',
            title: 'Screenshot anfordern',
            shortcut: 'ScreenShot', // wird zu /screenshot normalisiert
            content: 'Hallo {{requester.first_name}}, bitte senden Sie uns einen Screenshot zu {{ticket.number}}.',
            actorUserId: 2,
            actorRole: UserRole::TEAMLEAD,
        ));
        $this->assertSame('/screenshot', $created->shortcut, 'Shortcut wurde auf /screenshot normalisiert');
        $this->assertSame(1, $created->serviceCenterId, 'Service-Center-ID ist 1');
        $this->assertSame('canned_response_created', $env['audits'][array_key_last($env['audits'])]->action, 'Audit-Log canned_response_created geschrieben');

        // 5. Doppelter Shortcut wird mit ValidationException abgewiesen
        $duplicateBlocked = false;
        try {
            $cannedService->createCannedResponse(new CreateCannedResponseDto(
                serviceCenterId: null,
                category: 'Allgemein',
                title: 'Zweiter Screenshot',
                shortcut: '/screenshot',
                content: 'Duplikat',
                actorUserId: 1,
                actorRole: UserRole::ADMIN,
            ));
        } catch (ValidationException) {
            $duplicateBlocked = true;
        }
        $this->assertTrue($duplicateBlocked, 'Doppeltes Shortcut wirft ValidationException');

        // 6. Update, Toggle & Delete inkl. Audit-Log
        $updated = $cannedService->updateCannedResponse(new UpdateCannedResponseDto(
            id: $created->id,
            serviceCenterId: 1,
            category: 'Rückfragen',
            title: 'Screenshot anfordern (V2)',
            shortcut: '/screenshot',
            content: 'Aktualisierter Text für {{ticket.number}}',
            actorUserId: 2,
            actorRole: UserRole::TEAMLEAD,
        ));
        $this->assertSame('Screenshot anfordern (V2)', $updated->title, 'Titel aktualisiert');
        $this->assertSame('canned_response_updated', $env['audits'][array_key_last($env['audits'])]->action, 'Audit-Log canned_response_updated geschrieben');

        $toggled = $cannedService->toggleCannedResponse($created->id, false, 1);
        $this->assertFalse($toggled->isActive, 'Textbaustein deaktiviert');
        $this->assertSame('canned_response_toggled', $env['audits'][array_key_last($env['audits'])]->action, 'Audit-Log canned_response_toggled geschrieben');

        $cannedService->deleteCannedResponse($created->id, 1);
        $this->assertSame(null, $cannedService->findById($created->id), 'Textbaustein gelöscht');
        $this->assertSame('canned_response_deleted', $env['audits'][array_key_last($env['audits'])]->action, 'Audit-Log canned_response_deleted geschrieben');
    }

    private function testMacroCrudAndMultiStepExecution(): void
    {
        $env = $this->createTestEnvironment();
        /** @var MacroExecutionService $macroService */
        $macroService = $env['macroService'];
        /** @var MockCannedMacroPdo $pdo */
        $pdo = $env['pdo'];

        // Mehrstufiges Makro erstellen:
        // Schritt 1: ASSIGN_USER -> current_user
        // Schritt 2: SET_PRIORITY -> P2
        // Schritt 3: SET_STATUS -> in_progress
        // Schritt 4: ADD_COMMENT -> Öffentlicher Kommentar mit Platzhaltern
        // Schritt 5: SEND_EMAIL -> Ausgehende E-Mail an Melder mit Platzhaltern
        // Schritt 6: TRANSFER_SERVICE_CENTER -> Service-Center 2
        $macro = $macroService->createMacro(new CreateTicketMacroDto(
            serviceCenterId: 1,
            name: '1st-Level Eskalation & Kundeninfo',
            description: 'Übernimmt Ticket, setzt P2 + In Bearbeitung, kommentiert, mailt und übergibt an SC 2',
            actions: [
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::ASSIGN_USER,
                    actionValue: ['assign_to' => 'current_user'],
                    sortOrder: 1,
                ),
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::SET_PRIORITY,
                    actionValue: ['priority' => 'P2'],
                    sortOrder: 2,
                ),
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::SET_STATUS,
                    actionValue: ['status' => 'in_progress'],
                    sortOrder: 3,
                ),
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::ADD_COMMENT,
                    actionValue: [
                        'is_internal' => false,
                        'body'        => 'Hallo {{requester.first_name}}, Ihr Ticket {{ticket.number}} wird durch {{agent.name}} bearbeitet.',
                    ],
                    sortOrder: 4,
                ),
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::SEND_EMAIL,
                    actionValue: [
                        'recipient_type' => 'requester',
                        'subject'        => 'Zwischenstand zu Ihrem Anliegen',
                        'body'           => 'Sehr geehrte(r) {{requester.name}}, wir bearbeiten Ihr Ticket {{ticket.number}}.',
                    ],
                    sortOrder: 5,
                ),
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::TRANSFER_SERVICE_CENTER,
                    actionValue: ['service_center_id' => 2],
                    sortOrder: 6,
                ),
            ],
            actorUserId: 1,
            actorRole: UserRole::ADMIN,
        ));

        $this->assertSame(6, count($macro->actions), 'Makro enthält alle 6 Schritte');
        $this->assertSame('ticket_macro_created', $env['audits'][array_key_last($env['audits'])]->action, 'Audit-Log ticket_macro_created geschrieben');

        $txBefore = $pdo->beginTransactionCalls;
        $commitBefore = $pdo->commitCalls;

        // Makro auf Ticket #100 durch Agent #3 (Anna Bearbeiterin) ausführen
        $updatedTicket = $macroService->executeMacro(new ExecuteMacroDto(
            ticketId: 100,
            macroId: $macro->id,
            actorUserId: 3,
            actorRole: UserRole::AGENT,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        ));

        $this->assertSame($txBefore + 1, $pdo->beginTransactionCalls, 'Genau 1 Datenbanktransaktion für Makro-Ausführung geöffnet');
        $this->assertSame($commitBefore + 1, $pdo->commitCalls, 'Datenbanktransaktion wurde erfolgreich committed');
        $this->assertSame(0, $pdo->rollBackCalls, 'Kein Rollback bei fehlerfreier Makro-Ausführung');

        $this->assertSame(TicketStatus::IN_PROGRESS, $updatedTicket->status, 'Ticket-Status auf IN_PROGRESS gesetzt');
        $this->assertSame(Priority::P2_HIGH, $updatedTicket->priority, 'Ticket-Priorität auf P2_HIGH gesetzt');
        $this->assertSame(2, $updatedTicket->serviceCenterId, 'Ticket an Service-Center 2 übergeben');

        // Kommentare prüfen (1x ADD_COMMENT + 1x SEND_EMAIL Protokollkommentar)
        $ticketComments = $env['comments'][100] ?? [];
        $this->assertSame(2, count($ticketComments), 'Kommentar + E-Mail-Kommentar wurden angelegt');
        $this->assertTrue(
            str_contains($ticketComments[0]['body'], 'Hallo Max, Ihr Ticket IT-2026-0100 wird durch Anna Bearbeiterin bearbeitet.'),
            'Kommentar enthält interpolierte Platzhalter'
        );

        // E-Mail prüfen
        $this->assertSame(1, count($env['emails']), '1 ausgehende E-Mail in ticket_emails gespeichert');
        $this->assertSame('[IT-2026-0100] Zwischenstand zu Ihrem Anliegen', $env['emails'][0]->subject, 'E-Mail-Betreff mit Ticket-Tag versehen');

        // Aggregierter Audit-Log-Eintrag `macro_executed`
        $lastAudit = $env['audits'][array_key_last($env['audits'])];
        $this->assertSame('ticket', $lastAudit->entityType, 'Audit-Log entityType = ticket');
        $this->assertSame(100, $lastAudit->entityId, 'Audit-Log entityId = 100');
        $this->assertSame('macro_executed', $lastAudit->action, 'Aggregierter Audit-Log-Eintrag macro_executed');
        $this->assertSame($macro->id, $lastAudit->newValues['macro_id'] ?? null, 'Audit-Log enthält macro_id');
        $this->assertSame('1st-Level Eskalation & Kundeninfo', $lastAudit->newValues['macro_name'] ?? null, 'Audit-Log enthält macro_name');
        $this->assertSame(6, count($lastAudit->newValues['executed_actions'] ?? []), 'Audit-Log dokumentiert alle 6 ausgeführten Aktionen');
    }

    private function testMacroAtomicRollbackOnValidationOrStateFailure(): void
    {
        $env = $this->createTestEnvironment();
        /** @var MacroExecutionService $macroService */
        $macroService = $env['macroService'];
        /** @var MockCannedMacroPdo $pdo */
        $pdo = $env['pdo'];

        // Makro mit 3 Schritten:
        // 1. Kommentar hinzufügen (intern)
        // 2. Priorität auf P1 setzen
        // 3. Status auf CLOSED setzen (aus Status NEW lt. TicketStateMachine verboten!)
        $failingMacro = $macroService->createMacro(new CreateTicketMacroDto(
            serviceCenterId: 1,
            name: 'Ungültiges Direkt-Schließen-Makro',
            description: 'Schlägt im 3. Schritt an der TicketStateMachine fehl',
            actions: [
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::ADD_COMMENT,
                    actionValue: [
                        'is_internal' => true,
                        'body'        => 'Dieser Kommentar muss beim Rollback verworfen werden!',
                    ],
                    sortOrder: 1,
                ),
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::SET_PRIORITY,
                    actionValue: ['priority' => 'P1'],
                    sortOrder: 2,
                ),
                new MacroActionDefinitionDto(
                    actionType: MacroActionType::SET_STATUS,
                    actionValue: ['status' => 'closed'],
                    sortOrder: 3,
                ),
            ],
            actorUserId: 1,
            actorRole: UserRole::ADMIN,
        ));

        $ticketBefore = $env['tickets'][100];
        $commentsCountBefore = count($env['comments'][100] ?? []);
        $rollBacksBefore = $pdo->rollBackCalls;

        $exceptionThrown = false;
        try {
            $macroService->executeMacro(new ExecuteMacroDto(
                ticketId: 100,
                macroId: $failingMacro->id,
                actorUserId: 3,
                actorRole: UserRole::AGENT,
            ));
        } catch (InvalidStateTransitionException|ValidationException) {
            $exceptionThrown = true;
        }

        $this->assertTrue($exceptionThrown, 'Ungültiger Statusübergang im 3. Schritt wirft InvalidStateTransitionException/ValidationException');
        $this->assertSame($rollBacksBefore + 1, $pdo->rollBackCalls, 'PDO::rollBack() wurde aufgerufen');

        $ticketAfter = $env['tickets'][100];
        $commentsCountAfter = count($env['comments'][100] ?? []);

        $this->assertSame($ticketBefore->status, $ticketAfter->status, 'Ticket-Status blieb nach Rollback unverändert (NEW)');
        $this->assertSame($ticketBefore->priority, $ticketAfter->priority, 'Ticket-Priorität aus Schritt 2 wurde atomar zurückgerollt (P3)');
        $this->assertSame($ticketBefore->version, $ticketAfter->version, 'Ticket-Version wurde atomar zurückgerollt');
        $this->assertSame($commentsCountBefore, $commentsCountAfter, 'Kommentar aus Schritt 1 wurde atomar zurückgerollt');
    }

    private function testModuleDisabledBlocksOperationsAndHidesItems(): void
    {
        $env = $this->createTestEnvironment(moduleEnabled: false);
        /** @var CannedResponseService $cannedService */
        $cannedService = $env['cannedService'];
        /** @var MacroExecutionService $macroService */
        $macroService = $env['macroService'];

        $this->assertFalse($cannedService->isModuleEnabled(), 'CannedResponseService meldet deaktiviertes Modul');
        $this->assertFalse($macroService->isModuleEnabled(), 'MacroExecutionService meldet deaktiviertes Modul');
        $this->assertSame([], $cannedService->listActiveForServiceCenter(1), 'Keine aktiven Textbausteine bei deaktiviertem Modul');
        $this->assertSame([], $macroService->listActiveForServiceCenter(1), 'Keine aktiven Makros bei deaktiviertem Modul');

        $createCrBlocked = false;
        try {
            $cannedService->createCannedResponse(new CreateCannedResponseDto(
                serviceCenterId: 1,
                category: 'Test',
                title: 'Blockiert',
                shortcut: '/block',
                content: 'Text',
                actorUserId: 1,
                actorRole: UserRole::ADMIN,
            ));
        } catch (AuthorizationException) {
            $createCrBlocked = true;
        }
        $this->assertTrue($createCrBlocked, 'Erstellen von Textbausteinen ist bei deaktiviertem Modul gesperrt');

        $executeMacroBlocked = false;
        try {
            $macroService->executeMacro(new ExecuteMacroDto(
                ticketId: 100,
                macroId: 1,
                actorUserId: 3,
                actorRole: UserRole::AGENT,
            ));
        } catch (AuthorizationException) {
            $executeMacroBlocked = true;
        }
        $this->assertTrue($executeMacroBlocked, 'Ausführen von Makros ist bei deaktiviertem Modul gesperrt');
    }

    /**
     * @return array<string, mixed>
     */
    private function createTestEnvironment(bool $moduleEnabled = true): array
    {
        $pdo = new MockCannedMacroPdo();

        $tickets = [
            100 => $this->createDummyTicket(
                id: 100,
                ticketNumber: 'IT-2026-0100',
                title: 'VPN-Verbindung bricht ab',
                requesterName: 'Max Mustermann',
                requesterEmail: 'max.mustermann@example.org',
            ),
        ];

        $users = [
            1 => $this->createDummyUser(1, UserRole::ADMIN, 'Clara', 'Admin', 'admin@serviceanker.local'),
            2 => $this->createDummyUser(2, UserRole::TEAMLEAD, 'Thomas', 'Teamleiter', 'lead@serviceanker.local'),
            3 => $this->createDummyUser(3, UserRole::AGENT, 'Anna', 'Bearbeiterin', 'agent@serviceanker.local'),
        ];

        $serviceCenters = [
            1 => new ServiceCenter(id: 1, slug: 'it-service-desk', codePrefix: 'IT', name: 'IT-Service-Desk', isActive: true),
            2 => new ServiceCenter(id: 2, slug: 'facility-management', codePrefix: 'FM', name: 'Facility Management', isActive: true),
        ];

        $userCenterAssignments = [
            1 => [1, 2],
            2 => [1],
            3 => [1],
        ];

        $cannedResponses = [];
        $macros = [];
        $comments = [];
        $emails = [];
        $audits = [];

        // Snapshot für atomaren Rollback bei PDO::beginTransaction() / PDO::rollBack()
        $snapshot = null;
        $captureSnapshot = static function () use (&$snapshot, &$tickets, &$cannedResponses, &$macros, &$comments, &$emails, &$audits): void {
            $snapshot = [
                'tickets'         => $tickets,
                'cannedResponses' => $cannedResponses,
                'macros'          => $macros,
                'comments'        => $comments,
                'emails'          => $emails,
                'audits'          => $audits,
            ];
        };

        $pdo->registerRollbackCallback(static function () use (&$snapshot, &$tickets, &$cannedResponses, &$macros, &$comments, &$emails, &$audits): void {
            if ($snapshot !== null) {
                $tickets         = $snapshot['tickets'];
                $cannedResponses = $snapshot['cannedResponses'];
                $macros          = $snapshot['macros'];
                $comments        = $snapshot['comments'];
                $emails          = $snapshot['emails'];
                $audits          = $snapshot['audits'];
            }
        });

        $auditRepo = new class($pdo, $audits, $captureSnapshot) extends AuditLogRepository {
            private $capture;
            public function __construct(PDO $pdo, private array &$audits, callable $capture)
            {
                parent::__construct($pdo);
                $this->capture = $capture;
            }
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $now = null): int
            {
                $this->audits[] = $dto;
                return count($this->audits);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        $scRepo = new class($pdo, $serviceCenters, $userCenterAssignments) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private array &$centers, private array &$assignments)
            {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?ServiceCenter
            {
                return $this->centers[$id] ?? null;
            }
            public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool
            {
                return in_array($serviceCenterId, $this->assignments[$userId] ?? [], true);
            }
            public function isUserLeadOfCenter(int $serviceCenterId, int $userId): bool
            {
                return in_array($serviceCenterId, $this->assignments[$userId] ?? [], true);
            }
            public function findLeadCentersForUser(int $userId): array
            {
                $result = [];
                foreach ($this->assignments[$userId] ?? [] as $cid) {
                    if (isset($this->centers[$cid])) {
                        $result[] = $this->centers[$cid];
                    }
                }
                return $result;
            }
        };

        $userRepo = new class($pdo, $users) extends UserRepository {
            public function __construct(PDO $pdo, private array &$users)
            {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User
            {
                return $this->users[$id] ?? null;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array
            {
                return match ($roleId) {
                    1 => ['ticket.work', 'ticket.assign', 'sla.override', 'ticket.transfer_center', 'ticket.email.send', 'service_center.view_all', 'canned_response.manage', 'macro.manage'],
                    2 => ['ticket.work', 'ticket.assign', 'sla.override', 'ticket.transfer_center', 'ticket.email.send', 'canned_response.manage', 'macro.manage'],
                    3 => ['ticket.work', 'ticket.assign', 'sla.override', 'ticket.transfer_center', 'ticket.email.send'],
                    default => [],
                };
            }
        };

        $cannedRepo = new class($pdo, $cannedResponses) extends CannedResponseRepository {
            private int $autoId = 1;
            public function __construct(PDO $pdo, private array &$items)
            {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?CannedResponse
            {
                return $this->items[$id] ?? null;
            }
            public function findByShortcut(string $shortcut, ?int $excludeId = null): ?CannedResponse
            {
                foreach ($this->items as $item) {
                    if ($item->shortcut !== null && strtolower($item->shortcut) === strtolower($shortcut)) {
                        if ($excludeId !== null && $item->id === $excludeId) {
                            continue;
                        }
                        return $item;
                    }
                }
                return null;
            }
            public function findActiveForServiceCenter(?int $serviceCenterId = null, ?string $searchQuery = null, ?array $allowedServiceCenterIds = null): array
            {
                return array_values(array_filter(
                    $this->items,
                    static fn(CannedResponse $cr): bool => $cr->isActive && (
                        $serviceCenterId !== null
                            ? ($cr->serviceCenterId === null || $cr->serviceCenterId === $serviceCenterId)
                            : ($allowedServiceCenterIds === null || $cr->serviceCenterId === null || in_array($cr->serviceCenterId, $allowedServiceCenterIds, true))
                    )
                ));
            }
            public function insert(?int $serviceCenterId, string $category, string $title, ?string $shortcut, string $content, bool $isActive, ?int $createdByUserId, DateTimeImmutable $nowUtc): int
            {
                $id = $this->autoId++;
                $this->items[$id] = new CannedResponse(
                    id: $id,
                    serviceCenterId: $serviceCenterId,
                    category: $category,
                    title: $title,
                    shortcut: $shortcut,
                    content: $content,
                    isActive: $isActive,
                    createdByUserId: $createdByUserId,
                    createdAt: $nowUtc,
                    updatedAt: $nowUtc,
                );
                return $id;
            }
            public function update(int $id, ?int $serviceCenterId, string $category, string $title, ?string $shortcut, string $content, bool $isActive, DateTimeImmutable $nowUtc): bool
            {
                if (!isset($this->items[$id])) {
                    return false;
                }
                $old = $this->items[$id];
                $this->items[$id] = new CannedResponse(
                    id: $id,
                    serviceCenterId: $serviceCenterId,
                    category: $category,
                    title: $title,
                    shortcut: $shortcut,
                    content: $content,
                    isActive: $isActive,
                    createdByUserId: $old->createdByUserId,
                    createdAt: $old->createdAt,
                    updatedAt: $nowUtc,
                );
                return true;
            }
            public function updateActiveState(int $id, bool $isActive, DateTimeImmutable $nowUtc): bool
            {
                if (!isset($this->items[$id])) {
                    return false;
                }
                $old = $this->items[$id];
                $this->items[$id] = new CannedResponse(
                    id: $old->id,
                    serviceCenterId: $old->serviceCenterId,
                    category: $old->category,
                    title: $old->title,
                    shortcut: $old->shortcut,
                    content: $old->content,
                    isActive: $isActive,
                    createdByUserId: $old->createdByUserId,
                    createdAt: $old->createdAt,
                    updatedAt: $nowUtc,
                );
                return true;
            }
            public function delete(int $id): bool
            {
                unset($this->items[$id]);
                return true;
            }
        };

        $macroRepo = new class($pdo, $macros) extends TicketMacroRepository {
            private int $autoId = 1;
            private int $actionAutoId = 1;
            public function __construct(PDO $pdo, private array &$macros)
            {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?TicketMacro
            {
                return $this->macros[$id] ?? null;
            }
            public function findActiveForServiceCenter(?int $serviceCenterId = null, ?array $allowedServiceCenterIds = null): array
            {
                return array_values(array_filter(
                    $this->macros,
                    static fn(TicketMacro $m): bool => $m->isActive && (
                        $serviceCenterId !== null
                            ? ($m->serviceCenterId === null || $m->serviceCenterId === $serviceCenterId)
                            : ($allowedServiceCenterIds === null || $m->serviceCenterId === null || in_array($m->serviceCenterId, $allowedServiceCenterIds, true))
                    )
                ));
            }
            public function insertMacro(?int $serviceCenterId, string $name, ?string $description, bool $isActive, ?int $createdByUserId, DateTimeImmutable $nowUtc): int
            {
                $id = $this->autoId++;
                $this->macros[$id] = new TicketMacro(
                    id: $id,
                    serviceCenterId: $serviceCenterId,
                    name: $name,
                    description: $description,
                    isActive: $isActive,
                    createdByUserId: $createdByUserId,
                    createdAt: $nowUtc,
                    updatedAt: $nowUtc,
                    actions: [],
                );
                return $id;
            }
            public function replaceActionsForMacro(int $macroId, array $actions): void
            {
                if (!isset($this->macros[$macroId])) {
                    return;
                }
                $old = $this->macros[$macroId];
                $models = [];
                foreach ($actions as $idx => $dto) {
                    $models[] = new TicketMacroAction(
                        id: $this->actionAutoId++,
                        macroId: $macroId,
                        sortOrder: $dto->sortOrder > 0 ? $dto->sortOrder : $idx,
                        actionType: $dto->actionType,
                        actionValue: $dto->actionValue,
                    );
                }
                $this->macros[$macroId] = new TicketMacro(
                    id: $old->id,
                    serviceCenterId: $old->serviceCenterId,
                    name: $old->name,
                    description: $old->description,
                    isActive: $old->isActive,
                    createdByUserId: $old->createdByUserId,
                    createdAt: $old->createdAt,
                    updatedAt: $old->updatedAt,
                    actions: $models,
                );
            }
        };

        $ticketRepo = new class($pdo, $tickets, $comments, $captureSnapshot) extends TicketRepository {
            private $capture;
            private bool $snapshotTakenForTx = false;
            public function __construct(private PDO $mockPdo, private array &$tickets, private array &$comments, callable $capture)
            {
                parent::__construct($mockPdo);
                $this->capture = $capture;
            }
            private function ensureSnapshotIfInTx(): void
            {
                if (!$this->mockPdo->inTransaction()) {
                    $this->snapshotTakenForTx = false;
                    return;
                }
                if (!$this->snapshotTakenForTx) {
                    ($this->capture)();
                    $this->snapshotTakenForTx = true;
                }
            }
            public function findById(int $id): ?Ticket
            {
                if (!$this->mockPdo->inTransaction()) {
                    $this->snapshotTakenForTx = false;
                }
                return $this->tickets[$id] ?? null;
            }
            public function updateStatusWithOptimisticLock(int $ticketId, TicketStatus $newStatus, ?string $resolutionSummary, ?DateTimeImmutable $resolvedAtUtc, ?DateTimeImmutable $closedAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc): bool
            {
                $this->ensureSnapshotIfInTx();
                $cur = $this->tickets[$ticketId] ?? null;
                if ($cur === null || $cur->version !== $expectedVersion) {
                    return false;
                }
                $this->tickets[$ticketId] = $this->cloneTicket($cur, [
                    'status'            => $newStatus,
                    'resolutionSummary' => $resolutionSummary,
                    'resolvedAt'        => $resolvedAtUtc,
                    'closedAt'          => $closedAtUtc,
                    'version'           => $cur->version + 1,
                    'updatedAt'         => $nowUtc,
                ]);
                return true;
            }
            public function updateAssignmentWithOptimisticLock(int $ticketId, ?int $assignedAgentId, TicketStatus $newStatus, int $expectedVersion, DateTimeImmutable $nowUtc): bool
            {
                $this->ensureSnapshotIfInTx();
                $cur = $this->tickets[$ticketId] ?? null;
                if ($cur === null || $cur->version !== $expectedVersion) {
                    return false;
                }
                $this->tickets[$ticketId] = $this->cloneTicket($cur, [
                    'assignedAgentId' => $assignedAgentId,
                    'status'          => $newStatus,
                    'version'         => $cur->version + 1,
                    'updatedAt'       => $nowUtc,
                ]);
                return true;
            }
            public function updatePriorityAndSlaWithOptimisticLock(int $ticketId, Impact $impact, Urgency $urgency, Priority $priority, ?int $slaProfileId, ?DateTimeImmutable $firstResponseDueAtUtc, ?DateTimeImmutable $resolutionDueAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc, bool $isSlaExempt = false): bool
            {
                $this->ensureSnapshotIfInTx();
                $cur = $this->tickets[$ticketId] ?? null;
                if ($cur === null || $cur->version !== $expectedVersion) {
                    return false;
                }
                $this->tickets[$ticketId] = $this->cloneTicket($cur, [
                    'impact'    => $impact,
                    'urgency'   => $urgency,
                    'priority'  => $priority,
                    'version'   => $cur->version + 1,
                    'updatedAt' => $nowUtc,
                ]);
                return true;
            }
            public function transferServiceCenterWithOptimisticLock(int $ticketId, int $targetServiceCenterId, ?int $targetAgentId, TicketStatus $newStatus, int $expectedVersion, DateTimeImmutable $nowUtc): bool
            {
                $this->ensureSnapshotIfInTx();
                $cur = $this->tickets[$ticketId] ?? null;
                if ($cur === null || $cur->version !== $expectedVersion) {
                    return false;
                }
                $this->tickets[$ticketId] = $this->cloneTicket($cur, [
                    'serviceCenterId' => $targetServiceCenterId,
                    'assignedAgentId' => $targetAgentId,
                    'status'          => $newStatus,
                    'version'         => $cur->version + 1,
                    'updatedAt'       => $nowUtc,
                ]);
                return true;
            }
            public function insertComment(int $ticketId, ?int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int
            {
                $this->ensureSnapshotIfInTx();
                $this->comments[$ticketId][] = [
                    'author_id'   => $authorId,
                    'body'        => $body,
                    'is_internal' => $isInternal,
                ];
                return count($this->comments[$ticketId]);
            }
            public function markFirstResponded(int $ticketId, DateTimeImmutable $nowUtc): void {}
            public function updateCommentEmailId(int $commentId, int $emailId): void {}
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {}
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {}

            /** @param array<string, mixed> $overrides */
            private function cloneTicket(Ticket $t, array $overrides): Ticket
            {
                return new Ticket(
                    id: $t->id,
                    ticketNumber: $t->ticketNumber,
                    type: $t->type,
                    catalogItemId: $t->catalogItemId,
                    catalogItemName: $t->catalogItemName,
                    requesterId: $t->requesterId,
                    requesterName: $t->requesterName,
                    requesterDepartment: $t->requesterDepartment,
                    assignedAgentId: array_key_exists('assignedAgentId', $overrides) ? $overrides['assignedAgentId'] : $t->assignedAgentId,
                    assignedAgentName: $t->assignedAgentName,
                    masterTicketId: $t->masterTicketId,
                    title: $t->title,
                    description: $t->description,
                    category: $t->category,
                    status: $overrides['status'] ?? $t->status,
                    impact: $overrides['impact'] ?? $t->impact,
                    urgency: $overrides['urgency'] ?? $t->urgency,
                    priority: $overrides['priority'] ?? $t->priority,
                    customFields: $t->customFields,
                    resolutionSummary: array_key_exists('resolutionSummary', $overrides) ? $overrides['resolutionSummary'] : $t->resolutionSummary,
                    version: $overrides['version'] ?? $t->version,
                    resolvedAt: array_key_exists('resolvedAt', $overrides) ? $overrides['resolvedAt'] : $t->resolvedAt,
                    closedAt: array_key_exists('closedAt', $overrides) ? $overrides['closedAt'] : $t->closedAt,
                    createdAt: $t->createdAt,
                    updatedAt: $overrides['updatedAt'] ?? $t->updatedAt,
                    slaProfileId: $t->slaProfileId,
                    slaProfileName: $t->slaProfileName,
                    firstResponseDueAt: $t->firstResponseDueAt,
                    firstRespondedAt: $t->firstRespondedAt,
                    resolutionDueAt: $t->resolutionDueAt,
                    slaPausedSeconds: $t->slaPausedSeconds,
                    slaWarningSentAt: $t->slaWarningSentAt,
                    slaBreachedAt: $t->slaBreachedAt,
                    isSlaExempt: $t->isSlaExempt,
                    externalMessageId: $t->externalMessageId,
                    serviceCenterId: $overrides['serviceCenterId'] ?? $t->serviceCenterId,
                    serviceCenterName: $t->serviceCenterName,
                    externalAlarmId: $t->externalAlarmId,
                    requesterEmail: $t->requesterEmail,
                );
            }
        };

        $emailRepo = new class($pdo, $emails) extends TicketEmailRepository {
            public function __construct(PDO $pdo, private array &$emails)
            {
                parent::__construct($pdo);
            }
            public function insert(TicketEmail $email): int
            {
                $this->emails[] = $email;
                return count($this->emails);
            }
        };

        $moduleService = new class($pdo, $moduleEnabled) extends ModuleManagementService {
            public function __construct(PDO $pdo, private bool $enabled)
            {
                parent::__construct($pdo);
            }
            public function isEnabled(SystemModule|string $module): bool
            {
                return $this->enabled;
            }
        };

        $slaRepo = new class($pdo) extends SlaRepository {
            public function __construct(PDO $pdo)
            {
                parent::__construct($pdo);
            }
            public function findDefaultActiveProfile(): ?\App\Models\SlaProfile
            {
                return null;
            }
            public function findHolidaysByCalendar(string $calendarCode = 'DE-BW'): array
            {
                return [];
            }
        };

        $slaCalculator = new SlaCalculatorService($this->clock);
        $priorityMatrix = new PriorityMatrixService($slaCalculator, $this->clock);

        $cannedService = new CannedResponseService(
            pdo: $pdo,
            cannedResponseRepository: $cannedRepo,
            auditLogger: $auditLogger,
            clock: $this->clock,
            serviceCenterRepository: $scRepo,
            userRepository: $userRepo,
            moduleService: $moduleService,
        );

        $macroService = new MacroExecutionService(
            pdo: $pdo,
            macroRepository: $macroRepo,
            cannedResponseService: $cannedService,
            ticketRepository: $ticketRepo,
            userRepository: $userRepo,
            stateMachine: new TicketStateMachine(),
            priorityMatrix: $priorityMatrix,
            slaCalculator: $slaCalculator,
            slaRepository: $slaRepo,
            auditLogger: $auditLogger,
            eventDispatcher: new EventDispatcher(),
            clock: $this->clock,
            serviceCenterRepository: $scRepo,
            ticketEmailService: null,
            ticketEmailRepository: $emailRepo,
            smtpQueueService: null,
            moduleService: $moduleService,
        );

        return [
            'pdo'           => $pdo,
            'cannedService' => $cannedService,
            'macroService'  => $macroService,
            'tickets'       => &$tickets,
            'users'         => &$users,
            'comments'      => &$comments,
            'emails'        => &$emails,
            'audits'        => &$audits,
        ];
    }

    private function createDummyTicket(
        int $id,
        string $ticketNumber,
        string $title,
        string $requesterName,
        string $requesterEmail,
    ): Ticket {
        return new Ticket(
            id: $id,
            ticketNumber: $ticketNumber,
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: $requesterName,
            requesterDepartment: 'Buchhaltung',
            assignedAgentId: null,
            assignedAgentName: null,
            masterTicketId: null,
            title: $title,
            description: 'Testbeschreibung',
            category: 'Netzwerk',
            status: TicketStatus::NEW,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $this->now,
            updatedAt: $this->now,
            isSlaExempt: true,
            serviceCenterId: 1,
            serviceCenterName: 'IT-Service-Desk',
            requesterEmail: $requesterEmail,
        );
    }

    private function createDummyUser(
        int $id,
        UserRole $role,
        string $firstName,
        string $lastName,
        string $email,
    ): User {
        return new User(
            id: $id,
            roleId: $id,
            role: $role,
            roleName: $role->label(),
            username: strtolower($firstName),
            email: $email,
            passwordHash: 'hash',
            firstName: $firstName,
            lastName: $lastName,
            department: 'IT',
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $this->now,
            updatedAt: $this->now,
            roleSlug: $role->value,
        );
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

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                sprintf(
                    "Assertion fehlgeschlagen (%s): Erwartet %s, erhalten %s",
                    $message,
                    var_export($expected, true),
                    var_export($actual, true)
                )
            );
        }
    }
}

$test = new CannedResponsesAndMacrosTest();
$test->run();
