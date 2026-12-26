<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

use App\Controllers\MajorIncidentController;
use App\Controllers\TicketController;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\Core\LocaleContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\AuditLogFilterDto;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\DTOs\Csat\CsatMetricsDto;
use App\DTOs\Csat\CsatReportFilterDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\Macro\CreateCannedResponseDto;
use App\DTOs\Macro\CreateTicketMacroDto;
use App\DTOs\Macro\MacroActionDefinitionDto;
use App\DTOs\MajorIncident\BroadcastStatusUpdateDto;
use App\DTOs\MajorIncident\CloseMajorIncidentDto;
use App\DTOs\MajorIncident\DeclareMajorIncidentDto;
use App\DTOs\OverrideTicketPriorityDto;
use App\DTOs\Problem\ResolveProblemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestAdhocApprovalDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveLdapGroupMappingDto;
use App\DTOs\SaveMonitoredServiceDto;
use App\DTOs\SaveTicketTemplateDto;
use App\DTOs\SyncServiceCenterHandlersDto;
use App\DTOs\TestLdapBindDto;
use App\DTOs\TestLdapConnectionDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ApprovalStatus;
use App\Enums\AuthSource;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\LdapEncryption;
use App\Enums\LdapSyncStatus;
use App\Enums\MacroActionType;
use App\Enums\MajorIncidentEventType;
use App\Enums\MajorIncidentStatus;
use App\Enums\MIMResponderRole;
use App\Enums\NotificationEvent;
use App\Enums\Priority;
use App\Enums\ProblemStatus;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\ServiceCenterMemberRole;
use App\Enums\ServiceHealthStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\TransferNotificationMode;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\AuditLog;
use App\Models\CannedResponse;
use App\Models\ChangeApproval;
use App\Models\ChangeRequest;
use App\Models\CustomCiType;
use App\Models\CustomGroup;
use App\Models\LdapConfig;
use App\Models\LdapGroupMapping;
use App\Models\LdapUserRecord;
use App\Models\MailCenterProfile;
use App\Models\MajorIncident;
use App\Models\MajorIncidentResponder;
use App\Models\MonitoredService;
use App\Models\Problem;
use App\Models\Role;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\ServiceCenterGroup;
use App\Models\ServiceIncidentBroadcast;
use App\Models\SlaProfile;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketMacro;
use App\Models\TicketMacroAction;
use App\Models\User;
use App\Models\UserDeputy;
use App\Repositories\AuditLogRepository;
use App\Repositories\CannedResponseRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CsatRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\MajorIncidentRepository;
use App\Repositories\MajorIncidentTimelineRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\ReportingRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketMacroRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Repositories\WorkflowRepository;
use App\Services\AppProcurementAccessService;
use App\Services\ApprovalWorkflowService;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\CannedResponseService;
use App\Services\ChangeWorkflowService;
use App\Services\CmdbService;
use App\Services\Contracts\LdapClientInterface;
use App\Services\CsatService;
use App\Services\LdapSyncService;
use App\Services\MacroExecutionService;
use App\Services\MajorIncidentService;
use App\Services\NotificationPreferenceService;
use App\Services\PriorityMatrixService;
use App\Services\ProblemService;
use App\Services\ReportingService;
use App\Services\ServiceCatalogValidator;
use App\Services\ServiceCenterScopeService;
use App\Services\ServiceCenterService;
use App\Services\SlaCalculatorService;
use App\Services\StatusPageService;
use App\Services\TemplateManagementService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use App\Services\VulnerabilityAccessService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * In-Memory-Speicher für F-095 Governance-Tests (ohne externe DB-/PDO-Treiber-Abhängigkeit).
 */
final class F095MemoryStore
{
    /** @var array<int, User> */
    public array $users = [];
    /** @var array<int, Role> */
    public array $roles = [];
    /** @var array<int, list<string>> */
    public array $rolePermissions = [];
    /** @var array<int, ServiceCenter> */
    public array $serviceCenters = [];
    /** @var array<int, array<int, ServiceCenterMemberRole>> [centerId => [userId => role]] */
    public array $directUsers = [];
    /** @var array<int, CustomGroup> */
    public array $customGroups = [];
    /** @var array<int, list<int>> [groupId => list<userId>] */
    public array $customGroupMembers = [];
    /** @var array<int, list<ServiceCenterGroup>> [centerId => groups] */
    public array $centerGroups = [];
    /** @var array<int, list<string>> [userId => ldapGroupNames] */
    public array $userLdapGroups = [];
    /** @var list<UserDeputy> */
    public array $deputies = [];
    /** @var array<int, Ticket> */
    public array $tickets = [];
    /** @var array<int, Problem> */
    public array $problems = [];
    /** @var array<int, MajorIncident> */
    public array $majorIncidents = [];
    /** @var array<int, MonitoredService> */
    public array $services = [];
    /** @var array<int, ServiceIncidentBroadcast> */
    public array $broadcasts = [];
    /** @var array<int, CannedResponse> */
    public array $cannedResponses = [];
    /** @var array<int, TicketMacro> */
    public array $macros = [];
    /** @var array<int, ServiceCatalogItem> */
    public array $templates = [];
    /** @var array<int, TicketApproval> */
    public array $approvals = [];
    /** @var array<int, ChangeRequest> */
    public array $changes = [];
    /** @var array<int, ChangeApproval> */
    public array $changeApprovals = [];
    /** @var array<int, MailCenterProfile> */
    public array $mailProfiles = [];
    /** @var list<EnqueueMailDto> */
    public array $queuedMails = [];
    /** @var array<string, bool> ["userId:eventKey" => enabled] */
    public array $notificationPrefs = [];
    /** @var list<RecordAuditLogDto> */
    public array $audits = [];
    /** @var array<int, LdapGroupMapping> */
    public array $ldapMappings = [];
    /** @var list<array{service_center_id: int, rating: int}> */
    public array $csatResponses = [];
    /** @var array<string, SlaProfile> */
    public array $slaProfiles = [];
    public int $seq = 1000;
}

/**
 * Minimaler Mock-PDO mit Unterstützung für Transaktionen und `service_center_users`-SQL (LDAP-Sync).
 */
final class F095MockPdo extends PDO
{
    private bool $inTx = false;

    public function __construct(private F095MemoryStore $store)
    {
        // bewusst kein parent::__construct() -> kein PDO-Treiber erforderlich
    }

    public function beginTransaction(): bool { $this->inTx = true; return true; }
    public function commit(): bool { $this->inTx = false; return true; }
    public function rollBack(): bool { $this->inTx = false; return true; }
    public function inTransaction(): bool { return $this->inTx; }
    public function lastInsertId(?string $name = null): string { return (string) (++$this->store->seq); }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $store = $this->store;
        return new class($query, $store) extends PDOStatement {
            /** @var list<array<string, mixed>> */
            private array $rows = [];
            private int $cursor = 0;

            public function __construct(private string $sql, private F095MemoryStore $store) {}

            public function execute(?array $params = null): bool
            {
                $p   = $params ?? [];
                $sql = $this->sql;
                $this->rows   = [];
                $this->cursor = 0;

                if (stripos($sql, 'FROM `service_center_users`') !== false || stripos($sql, 'FROM service_center_users') !== false) {
                    $scId = (int) ($p[':sc_id'] ?? $p[':center_id'] ?? 0);
                    $uid  = (int) ($p[':user_id'] ?? 0);
                    if (isset($this->store->directUsers[$scId][$uid])) {
                        $this->rows[] = ['member_role' => $this->store->directUsers[$scId][$uid]->value];
                    }
                    return true;
                }

                if (stripos($sql, 'INSERT INTO `service_center_users`') !== false || stripos($sql, 'INSERT INTO service_center_users') !== false) {
                    $scId = (int) ($p[':sc_id'] ?? $p[':center_id'] ?? 0);
                    $uid  = (int) ($p[':user_id'] ?? 0);
                    $role = ServiceCenterMemberRole::tryFrom((string) ($p[':member_role'] ?? 'agent')) ?? ServiceCenterMemberRole::AGENT;
                    $this->store->directUsers[$scId][$uid] = $role;
                    return true;
                }

                if (stripos($sql, 'UPDATE `service_center_users`') !== false || stripos($sql, 'UPDATE service_center_users') !== false) {
                    $scId = (int) ($p[':sc_id'] ?? $p[':center_id'] ?? 0);
                    $uid  = (int) ($p[':user_id'] ?? 0);
                    if (stripos($sql, "'agent'") !== false) {
                        if (isset($this->store->directUsers[$scId][$uid]) && $this->store->directUsers[$scId][$uid] === ServiceCenterMemberRole::LEAD) {
                            $this->store->directUsers[$scId][$uid] = ServiceCenterMemberRole::AGENT;
                        }
                    } elseif (isset($p[':member_role'])) {
                        $role = ServiceCenterMemberRole::tryFrom((string) $p[':member_role']) ?? ServiceCenterMemberRole::AGENT;
                        $this->store->directUsers[$scId][$uid] = $role;
                    }
                    return true;
                }

                return true;
            }

            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
            {
                if (!isset($this->rows[$this->cursor])) {
                    return false;
                }
                return $this->rows[$this->cursor++];
            }

            public function fetchColumn(int $column = 0): mixed
            {
                $row = $this->fetch();
                if ($row === false) {
                    return false;
                }
                $vals = array_values($row);
                return $vals[$column] ?? false;
            }

            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
            {
                return $this->rows;
            }
        };
    }
}

/**
 * F-095: Service-Center-gebundene Teamlead-Steuerung (Option A: Fähigkeit × Mandat).
 */
class ServiceCenterScopedTeamleadGovernanceTest
{
    private int $assertions = 0;
    private F095MemoryStore $store;
    private F095MockPdo $pdo;
    private ClockInterface $clock;
    private DateTimeImmutable $now;

    private ServiceCenterRepository $scRepo;
    private UserRepository $userRepo;
    private RoleRepository $roleRepo;
    private AuditLogRepository $auditRepo;
    private AuditLoggerService $auditLogger;
    private ServiceCenterScopeService $scopeService;
    private TicketRepository $ticketRepo;
    private SlaRepository $slaRepo;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-11-15 10:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    public function runAll(): void
    {
        LocaleContext::set('de');

        $this->testEnumsTranslationsAndMultiDbmsMigrations();
        $this->testMixedServiceCenterRolesAcrossModules();
        $this->testFailClosedWithoutLeadServiceCenter();
        $this->testNoRbacBypassForRegularAgentWithLeadMandate();
        $this->testGroupPrecedenceValidationLdapSyncAndAudit();
        $this->testDynamicSlaEscalationWithoutHardcodedTeamleadAddress();
        $this->testWorkflowApproverSourceServiceCenterLead();
        $this->testConfidentialCentersAndCustomAdminHardening();
        $this->testTicketShowAndMajorIncidentWarRoomNonAdminRender();

        echo "✅ [OK] ServiceCenterScopedTeamleadGovernanceTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    // =========================================================================
    // Test 0: Enums, DE/EN-Übersetzungen, Multi-DBMS-Migrationen & kein Hardcode
    // =========================================================================

    private function testEnumsTranslationsAndMultiDbmsMigrations(): void
    {
        $this->assertSame('agent', ServiceCenterMemberRole::AGENT->value, 'Agent enum value');
        $this->assertSame('lead', ServiceCenterMemberRole::LEAD->value, 'Lead enum value');
        $this->assertFalse(ServiceCenterMemberRole::AGENT->isLead(), 'Agent isLead=false');
        $this->assertTrue(ServiceCenterMemberRole::LEAD->isLead(), 'Lead isLead=true');
        $this->assertSame('badge-primary', ServiceCenterMemberRole::LEAD->badgeClass(), 'Lead badge class');
        $this->assertSame('badge-neutral', ServiceCenterMemberRole::AGENT->badgeClass(), 'Agent badge class');

        LocaleContext::set('de');
        $this->assertSame('Teamleitung', ServiceCenterMemberRole::LEAD->label(), 'DE lead label');
        $this->assertSame('Bearbeiter', ServiceCenterMemberRole::AGENT->label(), 'DE agent label');
        $this->assertSame('Teamleitung des zuständigen Service-Centers', WorkflowApproverSource::SERVICE_CENTER_LEAD->label(), 'DE approver source label');

        LocaleContext::set('en');
        $this->assertSame('Team Lead', ServiceCenterMemberRole::LEAD->label(), 'EN lead label');
        $this->assertSame('Agent', ServiceCenterMemberRole::AGENT->label(), 'EN agent label');
        $this->assertSame('Responsible Service Center Team Lead', WorkflowApproverSource::SERVICE_CENTER_LEAD->label(), 'EN approver source label');
        LocaleContext::set('de');

        $root = dirname(__DIR__, 2);
        foreach ([
            'database/migrations/087_add_service_center_teamlead_scope.sql',
            'database/migrations/mysql/087_add_service_center_teamlead_scope.sql',
            'database/migrations/pgsql/087_add_service_center_teamlead_scope.sql',
            'database/migrations/sqlsrv/087_add_service_center_teamlead_scope.sql',
        ] as $rel) {
            $path = $root . '/' . $rel;
            $this->assertTrue(is_file($path), "Migration exists: {$rel}");
            $sql = (string) file_get_contents($path);
            $this->assertTrue(str_contains($sql, 'member_role'), "Migration {$rel} adds member_role");
            $this->assertTrue(str_contains($sql, 'target_member_role'), "Migration {$rel} adds target_member_role");
            $this->assertTrue(str_contains($sql, 'idx_scu_center_role'), "Migration {$rel} adds idx_scu_center_role");
        }

        $slaCode = (string) file_get_contents($root . '/app/Services/SlaCalculatorService.php');
        $this->assertFalse(str_contains($slaCode, 'teamlead@serviceanker.local'), 'SlaCalculatorService no longer contains hardcoded teamlead@serviceanker.local');
    }

    // =========================================================================
    // Test 1: Gemischte SC-Rollen („Lead in SC 1, Agent in SC 2“)
    // =========================================================================

    private function testMixedServiceCenterRolesAcrossModules(): void
    {
        $this->resetEnvironment();

        // User 2 (teamlead): Lead in SC 1, Agent in SC 2
        $this->assertSame([1, 2], $this->scopeService->resolveAccessibleCenterIds(2, 'teamlead'), 'User 2 accessible SCs = [1, 2]');
        $this->assertSame([1], $this->scopeService->resolveLeadCenterIds(2, 'teamlead'), 'User 2 lead SCs = [1]');
        $this->assertTrue($this->scopeService->canPerformLeadAction(2, 'teamlead', 1, 'sla.override'), 'User 2 leads SC 1');
        $this->assertFalse($this->scopeService->canPerformLeadAction(2, 'teamlead', 2, 'sla.override'), 'User 2 does NOT lead SC 2');

        // 1a. TicketService::overridePriorityAndSla (SC 1 erlaubt, SC 2 blockiert)
        $slaCalc    = new SlaCalculatorService($this->clock, $this->slaRepo, $this->ticketRepo, $this->userRepo, $this->auditLogger, $this->pdo, null, null, null, null, null, $this->scopeService, $this->createMailCenterProfileRepo());
        $prioMatrix = new PriorityMatrixService($slaCalc, $this->clock, $this->slaRepo);
        $ticketSvc  = new TicketService(
            pdo:                     $this->pdo,
            ticketRepository:        $this->ticketRepo,
            userRepository:          $this->userRepo,
            slaRepository:           $this->slaRepo,
            stateMachine:            new TicketStateMachine(),
            catalogValidator:        new ServiceCatalogValidator(),
            priorityMatrix:          $prioMatrix,
            slaCalculator:           $slaCalc,
            attachmentService:       new AttachmentService($this->ticketRepo, $this->clock),
            auditLogger:             $this->auditLogger,
            eventDispatcher:         new EventDispatcher(),
            clock:                   $this->clock,
            serviceCenterRepository: $this->scRepo,
            scopeService:            $this->scopeService,
        );

        $t1 = $ticketSvc->overridePriorityAndSla(new OverrideTicketPriorityDto(
            ticketId:        101,
            impact:          Impact::HIGH,
            urgency:         Urgency::HIGH,
            reason:          'Eskalation im eigenen Lead-Center SC 1',
            expectedVersion: 1,
            actorUserId:     2,
            actorRole:       UserRole::TEAMLEAD,
        ));
        $this->assertSame(Priority::P2_HIGH, $t1->priority, 'SC 1 priority override succeeds for SC 1 lead');

        $this->assertThrows(AuthorizationException::class, function () use ($ticketSvc): void {
            $ticketSvc->overridePriorityAndSla(new OverrideTicketPriorityDto(
                ticketId:        102,
                impact:          Impact::HIGH,
                urgency:         Urgency::HIGH,
                reason:          'Versuch auf SC 2 wo Benutzer nur Bearbeiter ist',
                expectedVersion: 1,
                actorUserId:     2,
                actorRole:       UserRole::TEAMLEAD,
            ));
        }, 'SC 2 priority override denied for SC 2 agent-only teamlead');

        // 1b. CannedResponseService (SC 1 erlaubt, SC 2 & Global blockiert)
        $cannedSvc = new CannedResponseService(
            pdo:                      $this->pdo,
            cannedResponseRepository: $this->createCannedResponseRepo(),
            auditLogger:              $this->auditLogger,
            clock:                    $this->clock,
            serviceCenterRepository:  $this->scRepo,
            userRepository:           $this->userRepo,
            scopeService:             $this->scopeService,
        );
        $cr = $cannedSvc->createCannedResponse(new CreateCannedResponseDto(
            serviceCenterId: 1,
            category:        'Allgemein',
            title:           'IT Antwortvorlage',
            shortcut:        '/ithelp',
            content:         'Hallo Welt',
            actorUserId:     2,
            actorRole:       UserRole::TEAMLEAD,
        ));
        $this->assertSame(1, $cr->serviceCenterId, 'Canned response created in SC 1');

        $this->assertThrows(AuthorizationException::class, function () use ($cannedSvc): void {
            $cannedSvc->createCannedResponse(new CreateCannedResponseDto(
                serviceCenterId: 2,
                category:        'Allgemein',
                title:           'Fremde Vorlage',
                shortcut:        '/other',
                content:         'Text',
                actorUserId:     2,
                actorRole:       UserRole::TEAMLEAD,
            ));
        }, 'Canned response denied in SC 2');

        $this->assertThrows(AuthorizationException::class, function () use ($cannedSvc): void {
            $cannedSvc->createCannedResponse(new CreateCannedResponseDto(
                serviceCenterId: null,
                category:        'Allgemein',
                title:           'Global',
                shortcut:        '/glob',
                content:         'Text',
                actorUserId:     2,
                actorRole:       UserRole::TEAMLEAD,
            ));
        }, 'Global canned response denied for teamlead');

        // 1c. MacroExecutionService (SC 1 erlaubt, SC 2 & Global blockiert)
        $macroSvc = new MacroExecutionService(
            pdo:                     $this->pdo,
            macroRepository:         $this->createTicketMacroRepo(),
            cannedResponseService:   $cannedSvc,
            ticketRepository:        $this->ticketRepo,
            userRepository:          $this->userRepo,
            stateMachine:            new TicketStateMachine(),
            priorityMatrix:          $prioMatrix,
            slaCalculator:           $slaCalc,
            slaRepository:           $this->slaRepo,
            auditLogger:             $this->auditLogger,
            eventDispatcher:         new EventDispatcher(),
            clock:                   $this->clock,
            serviceCenterRepository: $this->scRepo,
            scopeService:            $this->scopeService,
        );
        $macro = $macroSvc->createMacro(new CreateTicketMacroDto(
            serviceCenterId: 1,
            name:            'IT Standard-Notiz',
            description:     'Notiz',
            actions:         [new MacroActionDefinitionDto(MacroActionType::ADD_COMMENT, ['body' => 'Geprüft', 'is_internal' => true])],
            actorUserId:     2,
            actorRole:       UserRole::TEAMLEAD,
        ));
        $this->assertSame(1, $macro->serviceCenterId, 'Macro created in SC 1');

        $this->assertThrows(AuthorizationException::class, function () use ($macroSvc): void {
            $macroSvc->createMacro(new CreateTicketMacroDto(
                serviceCenterId: 2,
                name:            'SC2 Makro',
                description:     null,
                actions:         [new MacroActionDefinitionDto(MacroActionType::ADD_COMMENT, ['body' => 'Nope', 'is_internal' => true])],
                actorUserId:     2,
                actorRole:       UserRole::TEAMLEAD,
            ));
        }, 'Macro denied in SC 2');

        // 1d. TemplateManagementService (SC 1 erlaubt, SC 2 und Verschiebung SC 1 -> SC 2 blockiert)
        $tplSvc = new TemplateManagementService(
            pdo:                $this->pdo,
            repository:         $this->createServiceCatalogRepo(),
            auditLogRepository: $this->auditRepo,
            clock:              $this->clock,
            scopeService:       $this->scopeService,
            userRepository:     $this->userRepo,
        );
        $tpl = $tplSvc->createTemplate(new SaveTicketTemplateDto(
            name:                   'IT VPN Hilfe',
            slug:                   'it-vpn-hilfe',
            templateType:           TicketType::INCIDENT,
            category:               'Netzwerk',
            description:            'Hilfe bei VPN-Störungen',
            defaultServiceCenterId: 1,
        ), 2);
        $tplId = $tpl->id;
        $this->assertTrue($tplId > 0, 'Template created in SC 1');

        $this->assertThrows(AuthorizationException::class, function () use ($tplSvc): void {
            $tplSvc->createTemplate(new SaveTicketTemplateDto(
                name:                   'Facility Störung',
                slug:                   'facility-stoerung',
                templateType:           TicketType::INCIDENT,
                category:               'Gebäude',
                description:            'Test',
                defaultServiceCenterId: 2,
            ), 2);
        }, 'Template denied in SC 2');

        $this->assertThrows(AuthorizationException::class, function () use ($tplSvc, $tplId): void {
            $tplSvc->updateTemplate($tplId, new SaveTicketTemplateDto(
                name:                   'IT VPN Hilfe verschoben',
                slug:                   'it-vpn-hilfe',
                templateType:           TicketType::INCIDENT,
                category:               'Netzwerk',
                description:            'Versuch Verschiebung nach SC 2',
                defaultServiceCenterId: 2,
            ), 2);
        }, 'Template move SC 1 -> SC 2 denied');

        // 1e. StatusPageService (SC 1 erlaubt, SC 2 & globaler Broadcast blockiert)
        $statusSvc = new StatusPageService(
            repository:              $this->createStatusPageRepo(),
            auditLogger:             $this->auditLogger,
            clock:                   $this->clock,
            pdo:                     $this->pdo,
            userRepository:          $this->userRepo,
            ticketRepository:        $this->ticketRepo,
            serviceCenterRepository: $this->scRepo,
            scopeService:            $this->scopeService,
        );
        $srv1 = $statusSvc->createService(new SaveMonitoredServiceDto(
            id:              null,
            serviceCenterId: 1,
            name:            'VPN Gateway',
            description:     'Zentraler Zugang',
            currentStatus:   ServiceHealthStatus::OPERATIONAL,
        ), 2);
        $srv1Id = $srv1->id;
        $this->assertTrue($srv1Id > 0, 'Monitored service created in SC 1');

        $this->assertThrows(AuthorizationException::class, function () use ($statusSvc): void {
            $statusSvc->createService(new SaveMonitoredServiceDto(
                id:              null,
                serviceCenterId: 2,
                name:            'Facility Heizung',
                description:     'Nicht erlaubt',
                currentStatus:   ServiceHealthStatus::OPERATIONAL,
            ), 2);
        }, 'Monitored service denied in SC 2');

        $bc1 = $statusSvc->createBroadcast(new SaveBroadcastDto(
            id:                 null,
            serviceId:          $srv1Id,
            title:              'VPN Wartung',
            message:            'Kurze Unterbrechung',
            severity:           BroadcastSeverity::INFO,
            status:             BroadcastStatus::SCHEDULED,
            startTime:          $this->now,
            endTime:            null,
            pauseSla:           false,
            showBannerInPortal: true,
            userId:             2,
        ), 2);
        $this->assertTrue($bc1->id > 0, 'Broadcast created for SC 1 service');

        $this->assertThrows(AuthorizationException::class, function () use ($statusSvc): void {
            $statusSvc->createBroadcast(new SaveBroadcastDto(
                id:                 null,
                serviceId:          null,
                title:              'Globale Meldung',
                message:            'Nur Admin',
                severity:           BroadcastSeverity::WARNING,
                status:             BroadcastStatus::INVESTIGATING,
                startTime:          $this->now,
                endTime:            null,
                pauseSla:           false,
                showBannerInPortal: true,
                userId:             2,
            ), 2);
        }, 'Global broadcast denied for teamlead');

        // 1f. MajorIncidentService (SC 1 erlaubt, SC 2 blockiert)
        $mimSvc = new MajorIncidentService(
            pdo:                     $this->pdo,
            majorIncidentRepository: $this->createMajorIncidentRepo(),
            timelineRepository:      $this->createMajorIncidentTimelineRepo(),
            auditLogRepository:      $this->auditRepo,
            ticketRepository:        $this->ticketRepo,
            statusPageService:       $statusSvc,
            clock:                   $this->clock,
            serviceCenterRepository: $this->scRepo,
            scopeService:            $this->scopeService,
            userRepository:          $this->userRepo,
        );
        $mi = $mimSvc->declareMajorIncident(new DeclareMajorIncidentDto(
            ticketId:         101,
            commanderUserId:  2,
            businessImpact:   'Kernnetz gestört',
            autoSetP1:        false,
            syncStatusPage:   false,
            broadcastWebhook: false,
        ), 2);
        $this->assertTrue($mi->id > 0, 'Major incident declared on SC 1 ticket');

        $mimSvc->broadcastStatus(new BroadcastStatusUpdateDto(
            majorIncidentId:  $mi->id,
            userId:           2,
            message:          'Analyse läuft',
            statusUpdate:     MajorIncidentStatus::MITIGATED,
            syncStatusPage:   false,
            broadcastWebhook: false,
        ));
        $mimSvc->closeMajorIncident(new CloseMajorIncidentDto(
            majorIncidentId:  $mi->id,
            userId:           2,
            pirSummary:       'Ursache im Kernrouter behoben.',
            closeBasisTicket: false,
        ));
        $this->assertSame(MajorIncidentStatus::CLOSED, $this->store->majorIncidents[$mi->id]->currentStatus, 'Major incident closed in SC 1');

        $this->assertThrows(AuthorizationException::class, function () use ($mimSvc): void {
            $mimSvc->declareMajorIncident(new DeclareMajorIncidentDto(
                ticketId:         102,
                commanderUserId:  2,
                businessImpact:   'Unzulässig in SC 2',
                autoSetP1:        false,
                syncStatusPage:   false,
                broadcastWebhook: false,
            ), 2);
        }, 'Major incident declaration denied on SC 2 ticket');

        // 1g. ProblemService (SC 1 erlaubt, SC 2 blockiert)
        $probSvc = new ProblemService(
            pdo:                   $this->pdo,
            problemRepository:     $this->createProblemRepo(),
            problemLinkRepository: $this->createProblemLinkRepo(),
            auditLogRepository:    $this->auditRepo,
            ticketRepository:      $this->ticketRepo,
            clock:                 $this->clock,
            scopeService:          $this->scopeService,
            userRepository:        $this->userRepo,
        );
        $probSvc->resolveProblem(new ResolveProblemDto(
            problemId:            201,
            resolution:           'Firmware-Update auf allen Switches ausgerollt.',
            closeLinkedIncidents: false,
            actorUserId:          2,
        ));
        $probSvc->closeProblem(201, 2, 'Verifiziert und abgeschlossen.');
        $this->assertSame(ProblemStatus::CLOSED, $this->store->problems[201]->status, 'Problem resolved & closed in SC 1');

        $this->assertThrows(AuthorizationException::class, function () use ($probSvc): void {
            $probSvc->resolveProblem(new ResolveProblemDto(
                problemId:            202,
                resolution:           'Fremdes Service-Center SC 2',
                closeLinkedIncidents: false,
                actorUserId:          2,
            ));
        }, 'Problem resolve denied in SC 2');

        $this->assertThrows(AuthorizationException::class, function () use ($probSvc): void {
            $probSvc->closeProblem(202, 2, 'Abschluss in SC 2');
        }, 'Problem close denied in SC 2');
    }

    // =========================================================================
    // Test 2: Fail-Closed ohne Lead-SC (0 Lead-SCs)
    // =========================================================================

    private function testFailClosedWithoutLeadServiceCenter(): void
    {
        $this->resetEnvironment();

        // User 3: globale Rolle teamlead, aber nur 'agent' in SC 1 (0 Lead-SCs)
        $this->assertSame([1], $this->scopeService->resolveAccessibleCenterIds(3, 'teamlead'), 'User 3 accessible = [1]');
        $this->assertSame([], $this->scopeService->resolveLeadCenterIds(3, 'teamlead'), 'User 3 lead centers = [] (Fail-Closed)');
        $this->assertFalse($this->scopeService->canPerformLeadAction(3, 'teamlead', 1, 'sla.override'), 'User 3 cannot lead SC 1');

        $this->assertThrows(AuthorizationException::class, function (): void {
            $this->scopeService->assertCanLeadCenter(3, 'teamlead', 1, 'sla.override');
        }, 'assertCanLeadCenter throws for teamlead with 0 lead SCs');

        // CSAT fail-closed
        $csatSvc = new CsatService(
            pdo:                      $this->pdo,
            csatRepository:           $this->createCsatRepo(),
            serviceCenterRepository:  $this->scRepo,
            serviceCatalogRepository: $this->createServiceCatalogRepo(),
            userRepository:           $this->userRepo,
            slaRepository:            $this->slaRepo,
            auditLogger:              $this->auditLogger,
            clock:                    $this->clock,
            scopeService:             $this->scopeService,
        );
        $metricsNoLead = $csatSvc->getMetrics(new CsatReportFilterDto(), 3, UserRole::TEAMLEAD);
        $this->assertSame(0, $metricsNoLead->totalResponses, 'CSAT metrics fail-closed to 0 responses for 0-lead teamlead');
        $metricsLead1 = $csatSvc->getMetrics(new CsatReportFilterDto(), 2, UserRole::TEAMLEAD);
        $this->assertSame(1, $metricsLead1->totalResponses, 'CSAT metrics return only SC 1 feedback for SC 1 lead');

        // VulnerabilityAccessService::resolveReportServiceCenterIds fail-closed
        $vulnAccess = new VulnerabilityAccessService($this->scRepo, $this->createCmdbRepo(), $this->userRepo);
        $this->assertSame([], $vulnAccess->resolveReportServiceCenterIds(3, 'teamlead', []), 'Vuln reports fail-closed to [] for 0-lead teamlead');
        $this->assertSame([1], $vulnAccess->resolveReportServiceCenterIds(2, 'teamlead', []), 'Vuln reports scoped to [1] for SC 1 lead');
        $this->assertNull($vulnAccess->resolveReportServiceCenterIds(1, 'admin', []), 'Vuln reports unrestricted (null) for System-Admin');

        // ReportingService scoped to lead SCs
        $capturedReportScope = ['called' => false, 'ids' => null];
        $repRepo = new class($this->pdo, $capturedReportScope) extends ReportingRepository {
            public function __construct(PDO $pdo, private array &$captured) {}
            public function getScopedKpiMetrics(array $allowedCenterIds): array {
                $this->captured = ['called' => true, 'ids' => $allowedCenterIds];
                return [
                    'mttrMinutes' => 0,
                    'fcrPercent'  => 0.0,
                    'slaPercent'  => 0.0,
                    'totals'      => ['totalOpen' => ($allowedCenterIds === [] ? 0 : 2), 'totalResolved' => 0, 'totalBreached' => 0],
                    'byPriority'  => [],
                    'byStatus'    => [],
                    'byType'      => [],
                    'exemptStats' => ['exemptTickets' => 0, 'exemptPercentage' => 0.0],
                ];
            }
        };
        Session::set('user_id', 3);
        Session::set('role_slug', 'teamlead');
        Session::set('permissions', ['report.view', 'sla.override']);
        $reportingSvc = new ReportingService($repRepo, $this->auditLogger, $this->clock, $this->scopeService);
        $kpiNoLead = $reportingSvc->getKpiDashboard(3);
        $this->assertSame([], $capturedReportScope['ids'], 'ReportingService passes [] scope for 0-lead teamlead');
        $this->assertSame(0, $kpiNoLead->totalOpenBacklog, 'Reporting KPI returns 0 open tickets for 0-lead teamlead');

        // AppProcurementAccessService::canLeadProcurementCenter fail-closed
        $procAccess = new AppProcurementAccessService($this->pdo, $this->userRepo, $this->roleRepo, $this->scRepo);
        $procSc1    = $this->makeDummyProcurement(10, 1, 9);
        $ctxUser3   = $procAccess->buildContext(3, 'teamlead', ['procurement.manage']);
        $ctxUser2   = $procAccess->buildContext(2, 'teamlead', ['procurement.manage']);
        $this->assertFalse($procAccess->canLeadProcurementCenter($procSc1, $ctxUser3), 'User 3 (0-lead teamlead) cannot lead SC 1 procurement');
        $this->assertTrue($procAccess->canLeadProcurementCenter($procSc1, $ctxUser2), 'User 2 (SC 1 lead) can lead SC 1 procurement');
    }

    // =========================================================================
    // Test 3: Kein RBAC-Bypass für regulären Agenten mit SC-Lead-Mandat
    // =========================================================================

    private function testNoRbacBypassForRegularAgentWithLeadMandate(): void
    {
        $this->resetEnvironment();

        // User 4: globale Rolle 'agent' (ohne sla.override / canned_response.manage / macro.manage),
        // aber explizit als member_role = 'lead' in SC 1 eingetragen
        $this->assertTrue($this->scRepo->isUserLeadOfCenter(1, 4), 'Agent 4 has SC 1 lead mandate');
        $this->assertTrue($this->scopeService->isUserEligibleAsCenterLead($this->userRepo->findById(4)), 'Agent 4 is staff & eligible');
        $this->assertFalse($this->scopeService->hasAnyLeadPermission($this->userRepo->findPermissionSlugsByRoleId(3)), 'Agent 4 has NO global lead RBAC permissions');

        // Fähigkeit × Mandat: ohne globale RBAC-Berechtigung KEIN Leitungszugriff!
        $this->assertFalse($this->scopeService->canPerformLeadAction(4, 'agent', 1, 'sla.override'), 'Agent 4 blocked from sla.override despite SC-Lead');
        $this->assertFalse($this->scopeService->canPerformLeadAction(4, 'agent', 1, 'macro.manage'), 'Agent 4 blocked from macro.manage despite SC-Lead');

        $this->assertThrows(AuthorizationException::class, function (): void {
            $this->scopeService->assertCanLeadCenter(4, 'agent', 1, 'sla.override');
        }, 'assertCanLeadCenter rejects agent without global permission');

        $cannedSvc = new CannedResponseService(
            pdo:                      $this->pdo,
            cannedResponseRepository: $this->createCannedResponseRepo(),
            auditLogger:              $this->auditLogger,
            clock:                    $this->clock,
            serviceCenterRepository:  $this->scRepo,
            userRepository:           $this->userRepo,
            scopeService:             $this->scopeService,
        );
        $this->assertThrows(AuthorizationException::class, function () use ($cannedSvc): void {
            $cannedSvc->createCannedResponse(new CreateCannedResponseDto(
                serviceCenterId: 1,
                category:        'Allgemein',
                title:           'Agent Versuch',
                shortcut:        '/nope',
                content:         'Darf nicht klappen',
                actorUserId:     4,
                actorRole:       UserRole::AGENT,
            ));
        }, 'CannedResponseService blocks regular agent even with SC-Lead mandate');
    }

    // =========================================================================
    // Test 4: Gruppen-Präzedenz, Validierung, LDAP-Sync & Audit-Log
    // =========================================================================

    private function testGroupPrecedenceValidationLdapSyncAndAudit(): void
    {
        $this->resetEnvironment();
        $scSvc = new ServiceCenterService($this->pdo, $this->scRepo, $this->userRepo, $this->auditLogger, $this->clock);

        // Gruppen-Präzedenz: User 5 ist in Custom-Gruppe 10 (lead) UND 11 (agent) -> Lead gewinnt!
        $scSvc->syncHandlersByDto(new SyncServiceCenterHandlersDto(
            centerId:           1,
            leadUserIds:        [2],
            agentUserIds:       [3],
            customGroupIds:     [10, 11],
            ldapGroupNames:     ['SG_IT_Leads'],
            actorUserId:        1,
            leadCustomGroupIds: [10],
            leadLdapGroupNames: ['SG_IT_Leads'],
        ));

        $this->assertTrue($this->scRepo->isUserLeadOfCenter(1, 5), 'Group precedence: Lead custom group beats Agent custom group');
        $this->assertTrue($this->scRepo->isUserLeadOfCenter(1, 6), 'LDAP Lead group grants SC 1 lead status');
        $effectiveLeads = $this->scRepo->findLeadUserIds(1);
        $this->assertTrue(in_array(2, $effectiveLeads, true), 'Direct lead 2 in effective leads');
        $this->assertTrue(in_array(5, $effectiveLeads, true), 'Custom-group lead 5 in effective leads');
        $this->assertTrue(in_array(6, $effectiveLeads, true), 'LDAP-group lead 6 in effective leads');
        $this->assertFalse(in_array(3, $effectiveLeads, true), 'Agent-only user 3 NOT in effective leads');

        // Audit-Log enthält differenzierte Lead-/Agent-/Gruppen-Felder
        $lastAudit = end($this->store->audits);
        $this->assertTrue($lastAudit instanceof RecordAuditLogDto, 'Audit log entry recorded');
        $this->assertSame('service_center_handlers_synced', $lastAudit->action, 'Audit action matches');
        $this->assertTrue(is_array($lastAudit->newValues) && array_key_exists('lead_user_ids', $lastAudit->newValues), 'Audit contains lead_user_ids');
        $this->assertTrue(is_array($lastAudit->newValues) && array_key_exists('lead_custom_group_ids', $lastAudit->newValues), 'Audit contains lead_custom_group_ids');
        $this->assertTrue(is_array($lastAudit->newValues) && array_key_exists('lead_ldap_group_names', $lastAudit->newValues), 'Audit contains lead_ldap_group_names');

        // Unzulässige Lead-Benutzer (Requester=9, Revisor=7, Inaktiv=10) ablehnen
        $this->assertThrows(ValidationException::class, function () use ($scSvc): void {
            $scSvc->syncHandlersByDto(new SyncServiceCenterHandlersDto(1, [9], [], [], [], 1));
        }, 'Requester rejected as SC lead');

        $this->assertThrows(ValidationException::class, function () use ($scSvc): void {
            $scSvc->syncHandlersByDto(new SyncServiceCenterHandlersDto(1, [7], [], [], [], 1));
        }, 'Revisor rejected as SC lead');

        $this->assertThrows(ValidationException::class, function () use ($scSvc): void {
            $scSvc->syncHandlersByDto(new SyncServiceCenterHandlersDto(1, [10], [], [], [], 1));
        }, 'Inactive user rejected as SC lead');

        // LDAP-Mapping Validierung + Promotion + Fail-Closed Demotion
        $ldapConfigRepo = $this->createLdapConfigRepo();
        $ldapMapRepo    = $this->createLdapGroupMappingRepo();

        $ldapRecords = [
            new LdapUserRecord(
                dn:         'CN=ldapsync,OU=Users,DC=corp',
                username:   'ldapsync',
                email:      'ldapsync@corp.local',
                firstName:  'Laura',
                lastName:   'Sync',
                department: 'IT',
                phone:      null,
                guid:       'guid-ldap-1',
                groups:     ['CN=SG_SC2_Leads,OU=Groups,DC=corp'],
            ),
        ];
        $mockLdapClient = new class($ldapRecords) implements LdapClientInterface {
            /** @param list<LdapUserRecord> $records */
            public function __construct(public array $records) {}
            public function testConnection(TestLdapConnectionDto $dto): array { return ['ok' => true]; }
            public function testBind(TestLdapBindDto $dto): array { return ['ok' => true]; }
            public function authenticate(LdapConfig $config, string $username, string $password): bool { return true; }
            public function findUserByUsername(LdapConfig $config, string $username): ?LdapUserRecord { return $this->records[0] ?? null; }
            public function searchUsers(LdapConfig $config, ?string $customFilter = null, array $attributes = []): array { return $this->records; }
            public function searchGroups(LdapConfig $config, ?string $filter = null): array { return []; }
            public function addMemberToGroup(LdapConfig $config, string $groupDn, string $userDn): bool { return true; }
            public function removeMemberFromGroup(LdapConfig $config, string $groupDn, string $userDn): bool { return true; }
        };

        $ldapSyncSvc = new LdapSyncService($this->pdo, $ldapConfigRepo, $ldapMapRepo, $this->userRepo, $this->auditLogger, $mockLdapClient, $this->clock, $this->roleRepo);

        // Requester mit targetMemberRole=LEAD muss abgelehnt werden
        $this->assertThrows(ValidationException::class, function () use ($ldapSyncSvc): void {
            $ldapSyncSvc->saveMapping(new SaveLdapGroupMappingDto(
                ldapConfigId:          1,
                groupDn:               'CN=SG_Bad,OU=Groups,DC=corp',
                groupName:             'SG_Bad',
                targetRoleId:          6,
                targetServiceCenterId: 2,
                priority:              10,
                targetMemberRole:      ServiceCenterMemberRole::LEAD,
            ), null, 1);
        }, 'LDAP mapping rejects targetMemberRole=LEAD for requester role');

        $savedMapping = $ldapSyncSvc->saveMapping(new SaveLdapGroupMappingDto(
            ldapConfigId:          1,
            groupDn:               'CN=SG_SC2_Leads,OU=Groups,DC=corp',
            groupName:             'SG_SC2_Leads',
            targetRoleId:          2,
            targetServiceCenterId: 2,
            priority:              10,
            targetMemberRole:      ServiceCenterMemberRole::LEAD,
        ), null, 1);
        $this->assertSame(ServiceCenterMemberRole::LEAD, $savedMapping->targetMemberRole, 'LDAP mapping persisted targetMemberRole=LEAD');

        // Sync 1: Promotion in SC 2
        $ldapSyncSvc->sync(1);
        $syncedUser = $this->userRepo->findByUsername('ldapsync');
        $this->assertNotNull($syncedUser, 'LDAP user created');
        $this->assertTrue($this->scRepo->isUserLeadOfCenter(2, $syncedUser->id), 'LDAP sync promotes user to SC 2 lead');

        // Sync 2: Gruppenentzug -> Fail-Closed Demotion auf 'agent'
        $mockLdapClient->records = [
            new LdapUserRecord(
                dn:         'CN=ldapsync,OU=Users,DC=corp',
                username:   'ldapsync',
                email:      'ldapsync@corp.local',
                firstName:  'Laura',
                lastName:   'Sync',
                department: 'IT',
                phone:      null,
                guid:       'guid-ldap-1',
                groups:     [],
            ),
        ];
        $ldapSyncSvc->sync(1);
        $this->assertFalse($this->scRepo->isUserLeadOfCenter(2, $syncedUser->id), 'LDAP sync demotes SC 2 lead fail-closed after group removal');
    }

    // =========================================================================
    // Test 5: Dynamische SLA-Eskalation ohne teamlead@serviceanker.local
    // =========================================================================

    private function testDynamicSlaEscalationWithoutHardcodedTeamleadAddress(): void
    {
        $this->resetEnvironment();

        // SC 1 Leads: User 2 (de), User 4 (en), User 5 (opt-out für sla_breached)
        $this->store->directUsers[1][5] = ServiceCenterMemberRole::LEAD;
        $this->store->users[4] = $this->cloneUserLocale($this->store->users[4], 'en');
        $this->store->notificationPrefs['5:' . NotificationEvent::SLA_BREACHED->value] = false;

        $pastStart = new DateTimeImmutable('2026-11-10 08:00:00', new DateTimeZone('UTC'));
        $pastFrd   = new DateTimeImmutable('2026-11-10 09:00:00', new DateTimeZone('UTC'));
        $pastRd    = new DateTimeImmutable('2026-11-10 10:00:00', new DateTimeZone('UTC'));

        $this->store->tickets[301] = $this->makeTicket(301, 'IT-2026-0301', 1, null, 9, $pastStart, $pastFrd, $pastRd);
        $this->store->tickets[302] = $this->makeTicket(302, 'IT-2026-0302', 1, 2, 9, $pastStart, $pastFrd, $pastRd);
        $this->store->tickets[303] = $this->makeTicket(303, 'FM-2026-0303', 3, null, 9, $pastStart, $pastFrd, $pastRd);
        $this->store->tickets[304] = $this->makeTicket(304, 'OR-2026-0304', 4, null, 9, $pastStart, $pastFrd, $pastRd);

        $prefSvc = new NotificationPreferenceService($this->createNotificationPrefRepo(), $this->userRepo, $this->auditRepo, $this->pdo);
        $slaCalc = new SlaCalculatorService(
            clock:                         $this->clock,
            slaRepository:                 $this->slaRepo,
            ticketRepository:              $this->ticketRepo,
            userRepository:                $this->userRepo,
            auditLogger:                   $this->auditLogger,
            pdo:                           $this->pdo,
            notificationPreferenceService: $prefSvc,
            scopeService:                  $this->scopeService,
            mailCenterProfileRepository:   $this->createMailCenterProfileRepo(),
        );

        $slaCalc->checkAndEscalateActiveTickets();

        foreach ($this->store->queuedMails as $m) {
            $this->assertTrue(
                strtolower($m->recipientEmail) !== 'teamlead@serviceanker.local',
                'Never enqueue mail to hardcoded teamlead@serviceanker.local'
            );
        }

        // Ticket 301: SC 1 Leads 2 (de) & 4 (en) benachrichtigt; Opt-Out-Lead 5 & SC-2-Lead 11 ausgelassen
        $m301 = array_values(array_filter($this->store->queuedMails, static fn(EnqueueMailDto $m): bool => $m->ticketId === 301));
        $m301Emails = array_map(static fn(EnqueueMailDto $m): string => $m->recipientEmail, $m301);
        $this->assertTrue(in_array('lead1@corp.local', $m301Emails, true), 'SC 1 Lead 2 notified on unassigned breach');
        $this->assertTrue(in_array('agent4@corp.local', $m301Emails, true), 'SC 1 Lead 4 notified on unassigned breach');
        $this->assertFalse(in_array('group5@corp.local', $m301Emails, true), 'Opted-out Lead 5 skipped on sla_breached');
        $this->assertFalse(in_array('lead2@corp.local', $m301Emails, true), 'SC 2 Lead NOT notified for SC 1 ticket');

        // Ticket 302: User 2 (Agent = Lead) nur 1x benachrichtigt (Deduplizierung!), Co-Lead 4 erhält Eskalationskopie
        $m302 = array_values(array_filter($this->store->queuedMails, static fn(EnqueueMailDto $m): bool => $m->ticketId === 302));
        $m302Emails = array_map(static fn(EnqueueMailDto $m): string => $m->recipientEmail, $m302);
        $lead2Count = count(array_filter($m302Emails, static fn(string $e): bool => $e === 'lead1@corp.local'));
        $this->assertSame(1, $lead2Count, 'Assigned agent who is also SC lead receives breach mail exactly once');
        $this->assertTrue(in_array('agent4@corp.local', $m302Emails, true), 'Co-lead 4 receives breach escalation copy');

        // Ticket 303: Fallback auf transfer_notification_email
        $m303 = array_values(array_filter($this->store->queuedMails, static fn(EnqueueMailDto $m): bool => $m->ticketId === 303));
        $this->assertSame(['sc3-fallback@corp.local'], array_map(static fn(EnqueueMailDto $m): string => $m->recipientEmail, $m303), 'SC 3 falls back to transfer_notification_email');

        // Ticket 304: 0 Leads & kein Fallback -> 0 Mails
        $m304 = array_values(array_filter($this->store->queuedMails, static fn(EnqueueMailDto $m): bool => $m->ticketId === 304));
        $this->assertSame([], $m304, 'SC 4 without leads and without fallback queues 0 mails');

        // Audit-Log entityType=sla_escalation (sla_breach_leads_notified) protokolliert
        $escAudits = array_filter($this->store->audits, static fn(RecordAuditLogDto $a): bool => $a->entityType === 'sla_escalation' && $a->action === 'sla_breach_leads_notified');
        $this->assertTrue(count($escAudits) >= 2, 'SLA escalation audit logs recorded for notified SC leads');
    }

    // =========================================================================
    // Test 6: WorkflowApproverSource::SERVICE_CENTER_LEAD (Ticket, Change, Procurement)
    // =========================================================================

    private function testWorkflowApproverSourceServiceCenterLead(): void
    {
        $this->resetEnvironment();

        // User 8 als aktiver Stellvertreter von SC-1-Lead User 2
        $this->store->deputies[] = new UserDeputy(
            id:           1,
            userId:       2,
            deputyUserId: 8,
            validFrom:    '2026-11-01',
            validUntil:   '2026-12-01',
            isActive:     true,
            createdAt:    $this->now,
            updatedAt:    $this->now,
        );

        $deputyRepo = $this->createUserDeputyRepo();

        // 6a. Ticket Ad-hoc-Genehmigung mit SERVICE_CENTER_LEAD
        $approvalSvc = new ApprovalWorkflowService(
            pdo:                        $this->pdo,
            cmdbRepository:             $this->createCmdbRepo(),
            ticketRepository:           $this->ticketRepo,
            auditLogger:                $this->auditLogger,
            clock:                      $this->clock,
            workflowRepository:         $this->createWorkflowRepo(),
            slaRepository:              $this->slaRepo,
            deputyRepository:           $deputyRepo,
            customGroupRepository:      $this->createCustomGroupRepo(),
            ldapGroupMappingRepository: $this->createLdapGroupMappingRepo(),
            userRepository:             $this->userRepo,
            serviceCenterRepository:    $this->scRepo,
            scopeService:               $this->scopeService,
        );

        $approval = $approvalSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId:       101,
            title:          'Teamlead-Freigabe Sonderbeschaffung',
            requestReason:  'Freigabe durch zuständige SC-Teamleitung erforderlich',
            approverSource: WorkflowApproverSource::SERVICE_CENTER_LEAD,
            actorUserId:    3,
        ));
        $this->assertSame(WorkflowApproverSource::SERVICE_CENTER_LEAD->value, $approval->approverSource, 'Ad-hoc approval uses SERVICE_CENTER_LEAD');

        // SC-1-Lead (2) & aktiver Vertreter (8) JA; fremder SC-2-Teamlead (11) & SC-1-Agent (3) NEIN
        $this->assertTrue($approvalSvc->canUserDecideApprovalRegular($approval, 2, 'teamlead'), 'SC 1 Lead 2 authorized');
        $this->assertTrue($approvalSvc->canUserDecideApprovalRegular($approval, 8, 'agent'), 'Active deputy 8 authorized');
        $this->assertFalse($approvalSvc->canUserDecideApprovalRegular($approval, 11, 'teamlead'), 'Foreign SC 2 Teamlead 11 rejected');
        $this->assertFalse($approvalSvc->canUserDecideApprovalRegular($approval, 3, 'teamlead'), 'SC 1 agent-only 3 rejected');

        // Empfängerauflösung enthält SC-1-Leads & aktiven Vertreter
        $recipientIds = array_map(static fn(User $u): int => $u->id, $approvalSvc->resolveApprovalRecipientUsers($approval));
        $this->assertTrue(in_array(2, $recipientIds, true), 'Recipients include SC 1 Lead 2');
        $this->assertTrue(in_array(8, $recipientIds, true), 'Recipients include active deputy 8');
        $this->assertFalse(in_array(11, $recipientIds, true), 'Recipients exclude foreign SC 2 lead 11');

        // Selbstfreigabesperre (F-079): Ticket 105 mit Melder = SC-1-Lead User 2
        $this->store->tickets[105] = $this->makeTicket(105, 'IT-2026-0105', 1, 3, 2, $this->now, null, null);
        $selfApproval = $approvalSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId:       105,
            title:          'Eigenantrag von Lead 2',
            requestReason:  'Prüfung Selbstfreigabesperre',
            approverSource: WorkflowApproverSource::SERVICE_CENTER_LEAD,
            actorUserId:    3,
        ));
        $this->assertFalse($approvalSvc->canUserDecideApprovalRegular($selfApproval, 2, 'teamlead'), 'Self-approval ban blocks SC 1 Lead 2 on own ticket');
        $this->assertTrue($approvalSvc->canUserDecideApprovalRegular($selfApproval, 4, 'agent'), 'Co-lead 4 can approve Lead 2 ticket');

        // Ticket 106 in SC 4 (0 Leads) -> ValidationException
        $this->store->tickets[106] = $this->makeTicket(106, 'OR-2026-0106', 4, 1, 9, $this->now, null, null);
        $this->assertThrows(ValidationException::class, function () use ($approvalSvc): void {
            $approvalSvc->requestAdhocApproval(new RequestAdhocApprovalDto(
                ticketId:       106,
                title:          'Freigabe ohne Lead',
                requestReason:  'Muss abgewiesen werden',
                approverSource: WorkflowApproverSource::SERVICE_CENTER_LEAD,
                actorUserId:    1,
            ));
        }, 'Ad-hoc SERVICE_CENTER_LEAD rejected when SC has 0 active leads');

        // 6b. ChangeWorkflowService: Standard CAB Step 1 -> SERVICE_CENTER_LEAD
        $cwRepo = $this->createChangeWorkflowRepo();
        $cmRepo = $this->createChangeManagementRepo();
        $cwSvc  = new ChangeWorkflowService(
            pdo:                     $this->pdo,
            workflowRepository:      $cwRepo,
            changeRepository:        $cmRepo,
            auditLogRepository:      $this->auditRepo,
            clock:                   $this->clock,
            userRepository:          $this->userRepo,
            deputyRepository:        $deputyRepo,
            serviceCenterRepository: $this->scRepo,
            scopeService:            $this->scopeService,
        );

        $change = new ChangeRequest(
            id:                      501,
            changeNumber:            'CHG-2026-0501',
            templateId:              null,
            serviceCenterId:         1,
            requesterId:             9,
            assignedUserId:          3,
            title:                   'Firewall Update',
            description:             'Regelupdate',
            changeCategory:          ChangeCategory::MAINTENANCE,
            targetType:              ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId:        null,
            riskLevel:               ChangeRiskLevel::HIGH,
            impact:                  Impact::HIGH,
            urgency:                 Urgency::MEDIUM,
            priority:                Priority::P2_HIGH,
            changePhase:             ChangePhase::SUBMITTED,
            isEmergencyFastTrack:    false,
            emergencyJustification:  null,
            plannedStartAt:          $this->now,
            plannedEndAt:            $this->now->modify('+2 hours'),
            actualStartAt:           null,
            actualEndAt:             null,
            requiresDowntime:        false,
            estimatedDowntimeMinutes: 0,
            implementationPlan:      'Plan',
            rollbackPlan:            'Rollback',
            testPlan:                'Test',
            communicationPlan:       null,
            customFields:            null,
            publishMaintenanceWindow: false,
            monitoredServiceId:      null,
            broadcastId:             null,
            relatedProblemId:        null,
            relatedKnownErrorId:     null,
            pirSummary:              null,
            outcome:                 null,
            pirCompletedByUserId:    null,
            pirCompletedAt:          null,
            createdAt:               $this->now,
            updatedAt:               $this->now,
        );
        $this->store->changes[501] = $change;

        $cwSvc->initializeForChange($change, null, true);
        $changeApprovals = $cwRepo->findApprovalsByChangeId(501);
        $this->assertTrue(count($changeApprovals) >= 1, 'Default CAB workflow created approval steps');
        $step1 = $changeApprovals[0];
        $this->assertSame(WorkflowApproverSource::SERVICE_CENTER_LEAD->value, $step1->approverSource, 'CAB Step 1 uses SERVICE_CENTER_LEAD');
        $this->assertTrue($cwSvc->canUserDecideApprovalRegular($step1, 2, 'teamlead', 9), 'SC 1 Lead 2 can decide CAB Step 1');
        $this->assertTrue($cwSvc->canUserDecideApprovalRegular($step1, 8, 'agent', 9), 'Active deputy 8 can decide CAB Step 1');
        $this->assertFalse($cwSvc->canUserDecideApprovalRegular($step1, 11, 'teamlead', 9), 'Foreign SC 2 Teamlead 11 rejected for SC 1 CAB Step 1');
        $this->assertFalse($cwSvc->canUserDecideApprovalRegular($step1, 2, 'teamlead', 2), 'Self-approval ban blocks SC 1 Lead 2 on own Change');

        // 6c. AppProcurementAccessService: Gate assignee_type = 'service_center_lead' + SQL-Clause
        $procAccess = new AppProcurementAccessService($this->pdo, $this->userRepo, $this->roleRepo, $this->scRepo, null, $deputyRepo, $this->clock);
        $procSc1    = $this->makeDummyProcurement(10, 1, 9);
        $gateLead   = new AppProcurementGateInstance(
            id:                     701,
            procurementId:          10,
            stageKey:               'review',
            stageTitle:             'Fachprüfung',
            stageOrder:             1,
            gateKey:                'sc_lead_signoff',
            gateTitle:              'Freigabe Teamleitung',
            gateOrder:              1,
            dependsOnGateKeys:      [],
            assigneeType:           'service_center_lead',
            assigneeValue:          '1',
            status:                 ProcurementGateStatus::PENDING,
            formSchema:             [],
            formData:               [],
            conditionsText:         null,
            decisionComment:        null,
            aiAssisted:             false,
            aiSourceAttachmentIds:  [],
            decidedByUserId:        null,
            onBehalfOfUserId:       null,
            activatedAt:            $this->now,
            decidedAt:              null,
            createdAt:              $this->now,
            updatedAt:              $this->now,
            requiredApprovalsCount: 1,
            approvalsReceivedCount: 0,
        );
        $ctxLead2   = $procAccess->buildContext(2, 'teamlead', []);
        $ctxDeputy8 = $procAccess->buildContext(8, 'agent', []);
        $ctxOther11 = $procAccess->buildContext(11, 'teamlead', []);
        $ctxAgent3  = $procAccess->buildContext(3, 'teamlead', []);

        $this->assertTrue($procAccess->isAuthorizedForGate($gateLead, $procSc1, $ctxLead2), 'Procurement service_center_lead gate authorizes SC 1 Lead 2');
        $this->assertTrue($procAccess->isAuthorizedForGate($gateLead, $procSc1, $ctxDeputy8), 'Procurement service_center_lead gate authorizes active deputy 8');
        $this->assertFalse($procAccess->isAuthorizedForGate($gateLead, $procSc1, $ctxOther11), 'Procurement service_center_lead gate rejects foreign SC 2 Lead 11');
        $this->assertFalse($procAccess->isAuthorizedForGate($gateLead, $procSc1, $ctxAgent3), 'Procurement service_center_lead gate rejects SC 1 agent-only 3');

        $sqlClause = $procAccess->buildGateAccessSqlClause($ctxLead2);
        $this->assertTrue(str_contains($sqlClause['sql'], "assignee_type = 'service_center_lead'"), 'SQL clause includes service_center_lead predicate');
    }

    // =========================================================================
    // Test 7: Vertrauliche Service-Center & Custom-Admin-Rollen (Härtung)
    // =========================================================================

    private function testConfidentialCentersAndCustomAdminHardening(): void
    {
        $this->resetEnvironment();

        // User 12: Custom-Rolle 'dept_admin' mit base_role = 'admin' (KEIN echter System-Admin!)
        $this->assertSame([1], $this->scopeService->resolveLeadCenterIds(12, 'dept_admin'), 'Custom admin role does NOT bypass SC-lead scope');
        $this->assertTrue($this->scopeService->canPerformLeadAction(12, 'dept_admin', 1, 'sla.override'), 'Custom admin leads assigned SC 1');
        $this->assertFalse($this->scopeService->canPerformLeadAction(12, 'dept_admin', 2, 'sla.override'), 'Custom admin cannot bypass SC-lead check on SC 2');

        // Echter System-Admin (User 1, role_slug === 'admin') darf systemweit agieren
        $this->assertNull($this->scopeService->resolveLeadCenterIds(1, 'admin'), 'True System-Admin returns null (unrestricted)');
        $this->assertTrue($this->scopeService->canPerformLeadAction(1, 'admin', 2, 'sla.override'), 'True System-Admin bypasses SC-lead check');

        // Prüfer (Revisor, User 7) ist selbst bei direkter Zuordnung schreibgeschützt blockiert
        $this->store->directUsers[1][7] = ServiceCenterMemberRole::LEAD;
        $this->assertFalse($this->scopeService->canPerformLeadAction(7, 'revisor', 1, 'sla.override', null, true), 'Revisor always blocked from SC-lead actions');
        $this->assertSame([], $this->scopeService->resolveLeadCenterIds(7, 'revisor', true), 'Revisor has [] lead centers');

        // Vertrauliches SC 2: User 2 (Lead in SC 1, Agent in vertraulichem SC 2) -> kein Lead-Mandat
        $this->store->serviceCenters[2] = new ServiceCenter(2, 'facility', 'FAC', 'Facility Management', null, null, null, true, true, $this->now, $this->now);
        $this->assertTrue(in_array(2, $this->scopeService->resolveAccessibleCenterIds(2, 'teamlead'), true), 'User 2 remains accessible member of confidential SC 2');
        $this->assertFalse($this->scopeService->canPerformLeadAction(2, 'teamlead', 2, 'sla.override'), 'User 2 has no lead rights in confidential SC 2');
    }

    // =========================================================================
    // Test 8: Regression – TicketController::show() & MajorIncidentController::warRoom()
    //         für Nicht-Admin-Benutzer (u. a. nach IRM-Berechtigungsantrag)
    // =========================================================================

    private function testTicketShowAndMajorIncidentWarRoomNonAdminRender(): void
    {
        $this->resetEnvironment();

        // Realistisches IRM-Stellen-Berechtigungsantrag-Ticket (Melder = User 9, SC 1)
        $this->store->tickets[501] = new Ticket(
            id: 501,
            ticketNumber: 'IRM#2026-12-23-0001',
            type: TicketType::SERVICE_REQUEST,
            catalogItemId: null,
            catalogItemName: 'Berechtigungsantrag (IRM)',
            requesterId: 9,
            requesterName: 'Max Melder',
            requesterDepartment: 'IT',
            assignedAgentId: null,
            assignedAgentName: null,
            masterTicketId: null,
            title: 'Berechtigungsantrag: ERP Lesen (ERP-System) für Stelle Sachbearbeitung',
            description: 'Antrag auf Berechtigung im IRM für organisatorische Stelle.',
            category: 'Zugriff & Identität',
            status: TicketStatus::NEW,
            impact: Impact::LOW,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: [
                'recipient_type'     => 'position',
                'target_position_id' => 10,
                'target_position'    => 'Sachbearbeitung (SB-01)',
                'ci_id'              => 7,
                'entitlement_id'     => 14,
                'validity_type'      => 'permanent',
                'valid_until'        => null,
                'justification'      => 'Erforderlich für das Tagesgeschäft',
                'is_exception'       => false,
            ],
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $this->now,
            updatedAt: $this->now,
            slaProfileId: 3,
            firstResponseDueAt: $this->now->modify('+4 hours'),
            resolutionDueAt: $this->now->modify('+24 hours'),
            isSlaExempt: false,
            serviceCenterId: 1,
        );
        // Zweites Ticket in SC 2 (User 2 ist dort nur Agent, kein Lead)
        $this->store->tickets[502] = $this->makeTicket(502, 'INC#2026-12-23-0002', 2, null, 9, $this->now, $this->now->modify('+4 hours'), $this->now->modify('+24 hours'));

        $this->store->approvals[801] = new TicketApproval(
            id: 801,
            ticketId: 501,
            stepNumber: 1,
            approverId: 2,
            approverName: 'Thomas LeadIT',
            roleSlug: 'teamlead',
            status: ApprovalStatus::PENDING,
            comment: null,
            decidedAt: null,
            createdAt: $this->now,
        );
        $this->store->audits[] = new RecordAuditLogDto(
            actorUserId: 9,
            entityType:  'ticket',
            entityId:    501,
            action:      'ticket_created',
            oldValues:   null,
            newValues:   ['ticket_number' => 'IRM#2026-12-23-0001'],
        );

        $slaCalc     = new SlaCalculatorService($this->clock, $this->slaRepo, $this->ticketRepo, $this->userRepo, $this->auditLogger, $this->pdo, null, null, null, null, null, $this->scopeService, $this->createMailCenterProfileRepo());
        $prioMatrix  = new PriorityMatrixService($slaCalc, $this->clock, $this->slaRepo);
        $cmdbRepo    = $this->createCmdbRepo();
        $approvalSvc = new ApprovalWorkflowService(
            pdo:                        $this->pdo,
            cmdbRepository:             $cmdbRepo,
            ticketRepository:           $this->ticketRepo,
            auditLogger:                $this->auditLogger,
            clock:                      $this->clock,
            workflowRepository:         $this->createWorkflowRepo(),
            slaRepository:              $this->slaRepo,
            deputyRepository:           $this->createUserDeputyRepo(),
            customGroupRepository:      $this->createCustomGroupRepo(),
            ldapGroupMappingRepository: $this->createLdapGroupMappingRepo(),
            userRepository:             $this->userRepo,
            serviceCenterRepository:    $this->scRepo,
            scopeService:               $this->scopeService,
        );
        $ticketSvc = new TicketService(
            pdo:                     $this->pdo,
            ticketRepository:        $this->ticketRepo,
            userRepository:          $this->userRepo,
            slaRepository:           $this->slaRepo,
            stateMachine:            new TicketStateMachine(),
            catalogValidator:        new ServiceCatalogValidator(),
            priorityMatrix:          $prioMatrix,
            slaCalculator:           $slaCalc,
            attachmentService:       new AttachmentService($this->ticketRepo, $this->clock),
            auditLogger:             $this->auditLogger,
            eventDispatcher:         new EventDispatcher(),
            clock:                   $this->clock,
            serviceCenterRepository: $this->scRepo,
            scopeService:            $this->scopeService,
            approvalWorkflowService: $approvalSvc,
        );
        $cmdbSvc = new CmdbService($this->pdo, $cmdbRepo, $this->auditLogger, $this->clock);

        $ticketCtrl = new TicketController(
            ticketService:      $ticketSvc,
            approvalService:    $approvalSvc,
            cmdbService:        $cmdbSvc,
            ticketRepository:   $this->ticketRepo,
            userRepository:     $this->userRepo,
            auditLogRepository: $this->auditRepo,
            scopeService:       $this->scopeService,
        );

        $capturedHtml   = '';
        $capturedStatus = 0;
        $warnings       = [];

        $prevHandler = set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$warnings): bool {
            if (in_array($errno, [E_WARNING, E_USER_WARNING, E_NOTICE, E_USER_NOTICE], true)) {
                $warnings[] = "{$errstr} ({$errfile}:{$errline})";
                return true;
            }
            return false;
        });

        Response::$htmlHandler = static function (string $html, int $statusCode = 200) use (&$capturedHtml, &$capturedStatus): never {
            $capturedHtml   = $html;
            $capturedStatus = $statusCode;
            throw new RuntimeException('__HTML_CAPTURED__');
        };

        try {
            // 8a. Nicht-Admin-Melder (User 9) nach Weiterleitung von POST /irm/request -> GET /tickets/501
            $_SESSION = [];
            Session::set('user_id', 9);
            Session::set('role', 'requester');
            Session::set('role_slug', 'requester');
            Session::set('base_role', 'requester');
            Session::set('permissions', ['irm.catalog.request']);
            Session::set('csrf_token', 'test-csrf-token');
            Session::flash('success', Translator::trans('irm.messages.request_position_submitted'));

            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI']    = '/tickets/501';

            try {
                $ticketCtrl->show(new Request(), '501');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__HTML_CAPTURED__') {
                    throw $e;
                }
            }

            $this->assertSame(200, $capturedStatus, 'TicketController::show() liefert HTTP 200 für Nicht-Admin-Melder nach IRM-Berechtigungsantrag');
            $this->assertTrue(str_contains($capturedHtml, 'IRM#2026-12-23-0001'), 'Gerenderte Ticket-Ansicht enthält die IRM-Ticketnummer');
            $this->assertTrue(str_contains($capturedHtml, 'Berechtigungsantrag für organisatorische Stelle eingereicht'), 'Flash-Meldung wird auf der Ziel-Ticketseite statt auf einer 500-Seite angezeigt');
            $this->assertSame([], $warnings, 'TicketController::show() erzeugt für Nicht-Admin-Melder keine PHP-Warnungen (z. B. undefinierte Variablen)');

            // 8b. SC-Teamlead (User 2: Lead in SC 1, Agent in SC 2) mit audit.view & sla.override
            $_SESSION = [];
            Session::set('user_id', 2);
            Session::set('role', 'teamlead');
            Session::set('role_slug', 'teamlead');
            Session::set('base_role', 'teamlead');
            Session::set('permissions', ['ticket.view.all', 'ticket.work', 'sla.override', 'audit.view']);
            Session::set('csrf_token', 'test-csrf-token');

            $capturedHtml   = '';
            $capturedStatus = 0;
            try {
                $ticketCtrl->show(new Request(), '501');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__HTML_CAPTURED__') {
                    throw $e;
                }
            }
            $this->assertSame(200, $capturedStatus, 'TicketController::show() liefert HTTP 200 für Teamlead im eigenen Lead-SC 1');
            $this->assertTrue(str_contains($capturedHtml, '/tickets/501/priority'), 'SC-Lead in SC 1 sieht das SLA-/Prioritäts-Override-Formular ($canLeadTicketCenter = true)');
            $this->assertTrue(str_contains($capturedHtml, 'ticket_created'), 'Ticket-Audit-Trail lädt über $ticket->id echte Audit-Log-Einträge');
            $this->assertSame([], $warnings, 'TicketController::show() für Teamlead in SC 1 erzeugt keine PHP-Warnungen');

            // SC 2: User 2 ist dort nur Agent -> canLeadTicketCenter = false (kein Override-Formular)
            $capturedHtml   = '';
            $capturedStatus = 0;
            try {
                $ticketCtrl->show(new Request(), '502');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__HTML_CAPTURED__') {
                    throw $e;
                }
            }
            $this->assertSame(200, $capturedStatus, 'TicketController::show() liefert HTTP 200 für Teamlead als Agent in fremdem SC 2');
            $this->assertFalse(str_contains($capturedHtml, '/tickets/502/priority'), 'SC-Agent in SC 2 erhält kein SLA-/Prioritäts-Override-Formular ($canLeadTicketCenter = false)');
            $this->assertSame([], $warnings, 'TicketController::show() für Agent in SC 2 erzeugt keine PHP-Warnungen');

            // 8c. MajorIncidentController::warRoom() für Nicht-Admin-Teamlead (SC 1 Lead vs. SC 2 Agent)
            $miRepo       = $this->createMajorIncidentRepo();
            $timelineRepo = $this->createMajorIncidentTimelineRepo();
            $statusSvc    = new StatusPageService(
                repository:              $this->createStatusPageRepo(),
                auditLogger:             $this->auditLogger,
                clock:                   $this->clock,
                pdo:                     $this->pdo,
                userRepository:          $this->userRepo,
                ticketRepository:        $this->ticketRepo,
                serviceCenterRepository: $this->scRepo,
                scopeService:            $this->scopeService,
            );
            $mimSvc       = new MajorIncidentService(
                pdo:                     $this->pdo,
                majorIncidentRepository: $miRepo,
                timelineRepository:      $timelineRepo,
                auditLogRepository:      $this->auditRepo,
                ticketRepository:        $this->ticketRepo,
                statusPageService:       $statusSvc,
                clock:                   $this->clock,
                serviceCenterRepository: $this->scRepo,
                scopeService:            $this->scopeService,
                userRepository:          $this->userRepo,
            );
            $this->store->majorIncidents[901] = new MajorIncident(
                id: 901,
                ticketId: 501,
                commanderUserId: 2,
                bridgeUrl: null,
                businessImpact: 'SC 1 Ausfall',
                currentStatus: MajorIncidentStatus::ACTIVE,
                startedAt: $this->now,
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now,
                updatedAt: $this->now,
                ticketNumber: 'IRM#2026-12-23-0001',
                ticketTitle: 'SC 1 Störung',
                ticketPriority: Priority::P1_CRITICAL,
                ticketStatus: TicketStatus::IN_PROGRESS,
                commanderName: 'Thomas LeadIT',
            );
            $this->store->majorIncidents[902] = new MajorIncident(
                id: 902,
                ticketId: 502,
                commanderUserId: 11,
                bridgeUrl: null,
                businessImpact: 'SC 2 Ausfall',
                currentStatus: MajorIncidentStatus::ACTIVE,
                startedAt: $this->now,
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now,
                updatedAt: $this->now,
                ticketNumber: 'INC#2026-12-23-0002',
                ticketTitle: 'SC 2 Störung',
                ticketPriority: Priority::P1_CRITICAL,
                ticketStatus: TicketStatus::IN_PROGRESS,
                commanderName: 'Felix LeadSC2',
            );

            $mimCtrl = new MajorIncidentController(
                majorIncidentService:    $mimSvc,
                majorIncidentRepository: $miRepo,
                ticketRepository:        $this->ticketRepo,
                userRepository:          $this->userRepo,
                serviceCenterRepository: $this->scRepo,
                scopeService:            $this->scopeService,
            );

            $_SESSION = [];
            Session::set('user_id', 2);
            Session::set('role', 'teamlead');
            Session::set('role_slug', 'teamlead');
            Session::set('base_role', 'teamlead');
            Session::set('permissions', ['major_incident.view', 'major_incident.manage', 'major_incident.broadcast']);
            Session::set('csrf_token', 'test-csrf-token');

            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI']    = '/major-incidents/901/war-room';
            $capturedHtml   = '';
            $capturedStatus = 0;
            try {
                $mimCtrl->warRoom(new Request(), '901');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__HTML_CAPTURED__') {
                    throw $e;
                }
            }
            $this->assertSame(200, $capturedStatus, 'MajorIncidentController::warRoom() liefert HTTP 200 für Nicht-Admin-Teamlead in SC 1 (kein Undefined $actorUserId)');
            $this->assertTrue(str_contains($capturedHtml, '/major-incidents/901/status'), 'War-Room zeigt Steuerungsformular für SC-Lead in SC 1');
            $this->assertSame([], $warnings, 'MajorIncidentController::warRoom() in SC 1 erzeugt keine PHP-Warnungen');

            $_SERVER['REQUEST_URI'] = '/major-incidents/902/war-room';
            $capturedHtml   = '';
            $capturedStatus = 0;
            try {
                $mimCtrl->warRoom(new Request(), '902');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__HTML_CAPTURED__') {
                    throw $e;
                }
            }
            $this->assertSame(200, $capturedStatus, 'MajorIncidentController::warRoom() liefert HTTP 200 für Nicht-Admin-Agent in SC 2');
            $this->assertFalse(str_contains($capturedHtml, '/major-incidents/902/status'), 'War-Room blendet Leitungs-Statusformular für SC-Agent in SC 2 aus');
            $this->assertSame([], $warnings, 'MajorIncidentController::warRoom() in SC 2 erzeugt keine PHP-Warnungen');
        } finally {
            Response::$htmlHandler = null;
            if ($prevHandler !== null) {
                set_error_handler($prevHandler);
            } else {
                restore_error_handler();
            }
            $_SESSION = [];
        }
    }

    // =========================================================================
    // Test-Fixture & In-Memory-Repositories
    // =========================================================================

    private function resetEnvironment(): void
    {
        $this->store = new F095MemoryStore();
        $this->pdo   = new F095MockPdo($this->store);

        // Rollen
        $this->store->roles = [
            1 => new Role(1, 'admin', 'Administrator', null, true, UserRole::ADMIN, $this->now),
            2 => new Role(2, 'teamlead', 'Teamleitung', null, true, UserRole::TEAMLEAD, $this->now),
            3 => new Role(3, 'agent', 'Bearbeiter', null, true, UserRole::AGENT, $this->now),
            4 => new Role(4, 'revisor', 'Prüfer', null, true, UserRole::REVISOR, $this->now),
            5 => new Role(5, 'approver', 'Genehmiger', null, true, UserRole::APPROVER, $this->now),
            6 => new Role(6, 'requester', 'Melder', null, true, UserRole::REQUESTER, $this->now),
            7 => new Role(7, 'dept_admin', 'Abteilungs-Admin', null, false, UserRole::ADMIN, $this->now),
        ];

        $leadPerms = [
            'sla.override',
            'canned_response.manage',
            'macro.manage',
            'template.manage',
            'service_status.manage',
            'problem.close',
            'major_incident.declare',
            'major_incident.manage',
            'major_incident.broadcast',
            'major_incident.close',
            'report.view',
            'csat.view',
            'mail.monitor',
            'ticket.work',
            'ticket.approval.request',
        ];
        $this->store->rolePermissions = [
            1 => $leadPerms,
            2 => $leadPerms,
            3 => ['ticket.work', 'ticket.approval.request'],
            4 => ['report.view', 'csat.view'],
            5 => [],
            6 => [],
            7 => $leadPerms,
        ];

        // Service-Center
        $this->store->serviceCenters = [
            1 => new ServiceCenter(1, 'it', 'IT', 'IT Service Desk', null, null, null, false, true, $this->now, $this->now),
            2 => new ServiceCenter(2, 'facility', 'FAC', 'Facility Management', null, null, null, false, true, $this->now, $this->now),
            3 => new ServiceCenter(3, 'fm-fallback', 'FM', 'Gebäude-Notdienst', null, null, null, false, true, $this->now, $this->now),
            4 => new ServiceCenter(4, 'orga-empty', 'OR', 'Orga ohne Leitung', null, null, null, false, true, $this->now, $this->now),
        ];

        $this->store->mailProfiles[3] = new MailCenterProfile(
            id:                        1,
            serviceCenterId:           3,
            inboundAccountId:          null,
            outboundAccountId:         null,
            senderDisplayName:         null,
            emailSignatureHtml:        null,
            emailSignatureText:        null,
            autoReplyEnabled:          false,
            autoReplySubjectTemplate:  null,
            autoReplyBodyTemplate:     null,
            createdAt:                 $this->now,
            updatedAt:                 $this->now,
            transferNotificationMode:  TransferNotificationMode::DISTRIBUTION_EMAIL,
            transferNotificationEmail: 'sc3-fallback@corp.local',
        );

        // Benutzer
        $this->store->users = [
            1  => $this->makeUser(1,  1, UserRole::ADMIN,     'admin',      'admin',      'admin@corp.local',   'Clara',  'Admin',     true),
            2  => $this->makeUser(2,  2, UserRole::TEAMLEAD,  'teamlead',   'lead1',      'lead1@corp.local',   'Thomas', 'LeadIT',    true),
            3  => $this->makeUser(3,  2, UserRole::TEAMLEAD,  'teamlead',   'nolead',     'nolead@corp.local',  'Nora',   'NoLead',    true),
            4  => $this->makeUser(4,  3, UserRole::AGENT,     'agent',      'agent4',     'agent4@corp.local',  'Anna',   'AgentLead', true),
            5  => $this->makeUser(5,  2, UserRole::TEAMLEAD,  'teamlead',   'group5',     'group5@corp.local',  'Georg',  'GroupLead', true),
            6  => $this->makeUser(6,  2, UserRole::TEAMLEAD,  'teamlead',   'ldap6',      'ldap6@corp.local',   'Lukas',  'LdapLead',  true),
            7  => $this->makeUser(7,  4, UserRole::REVISOR,   'revisor',    'revisor7',   'rev7@corp.local',    'Rita',   'Revisor',   true),
            8  => $this->makeUser(8,  3, UserRole::AGENT,     'agent',      'deputy8',    'deputy8@corp.local', 'David',  'Deputy',    true),
            9  => $this->makeUser(9,  6, UserRole::REQUESTER, 'requester',  'requester9', 'req9@corp.local',    'Max',    'Melder',    true),
            10 => $this->makeUser(10, 2, UserRole::TEAMLEAD,  'teamlead',   'inactive10', 'inact10@corp.local', 'Ina',    'Inaktiv',   false),
            11 => $this->makeUser(11, 2, UserRole::TEAMLEAD,  'teamlead',   'lead2',      'lead2@corp.local',   'Felix',  'LeadSC2',   true),
            12 => $this->makeUser(12, 7, UserRole::ADMIN,     'dept_admin', 'deptadmin',  'dadmin@corp.local',  'Dieter', 'DeptAdmin', true),
        ];

        // Direkte SC-Mitgliedschaften
        $this->store->directUsers = [
            1 => [
                2  => ServiceCenterMemberRole::LEAD,
                3  => ServiceCenterMemberRole::AGENT,
                4  => ServiceCenterMemberRole::LEAD,
                12 => ServiceCenterMemberRole::LEAD,
            ],
            2 => [
                2  => ServiceCenterMemberRole::AGENT,
                11 => ServiceCenterMemberRole::LEAD,
                12 => ServiceCenterMemberRole::AGENT,
            ],
            3 => [],
            4 => [],
        ];

        // Custom- & LDAP-Gruppen
        $this->store->customGroups = [
            10 => new CustomGroup(10, 'it-leads', 'IT Leitungskreis', null, true, $this->now, $this->now),
            11 => new CustomGroup(11, 'it-agents', 'IT Alle Bearbeiter', null, true, $this->now, $this->now),
        ];
        $this->store->customGroupMembers = [10 => [5], 11 => [5]];
        $this->store->userLdapGroups     = [6 => ['SG_IT_Leads']];

        // SLA-Profile
        $this->store->slaProfiles = [
            Priority::P1_CRITICAL->value => new SlaProfile(1, 'p1', 'P1 Kritisch', Priority::P1_CRITICAL, 15, 120, 80, 'Europe/Berlin', 'DE-BUND', true, [1, 2, 3, 4, 5], '08:00:00', '17:00:00', true, $this->now, $this->now),
            Priority::P2_HIGH->value     => new SlaProfile(2, 'p2', 'P2 Hoch', Priority::P2_HIGH, 30, 240, 80, 'Europe/Berlin', 'DE-BUND', true, [1, 2, 3, 4, 5], '08:00:00', '17:00:00', true, $this->now, $this->now),
            Priority::P3_MEDIUM->value   => new SlaProfile(3, 'p3', 'P3 Mittel', Priority::P3_MEDIUM, 60, 480, 80, 'Europe/Berlin', 'DE-BUND', true, [1, 2, 3, 4, 5], '08:00:00', '17:00:00', true, $this->now, $this->now),
            Priority::P4_LOW->value      => new SlaProfile(4, 'p4', 'P4 Niedrig', Priority::P4_LOW, 120, 960, 80, 'Europe/Berlin', 'DE-BUND', true, [1, 2, 3, 4, 5], '08:00:00', '17:00:00', true, $this->now, $this->now),
        ];

        // Standard-Tickets, Probleme, CSAT
        $this->store->tickets[101] = $this->makeTicket(101, 'IT-2026-0101', 1, 3, 9, $this->now, null, null);
        $this->store->tickets[102] = $this->makeTicket(102, 'FAC-2026-0102', 2, 2, 9, $this->now, null, null);

        $this->store->problems[201] = new Problem(201, 'PRB-2026-0201', 1, 'Switch Ausfälle', 'Wiederkehrende Ausfälle', ProblemStatus::UNDER_INVESTIGATION, Priority::P3_MEDIUM, 2, null, null, null, null, null, null, null, null, null, 2, $this->now, $this->now);
        $this->store->problems[202] = new Problem(202, 'PRB-2026-0202', 2, 'Heizungsstörung', 'Druckverlust', ProblemStatus::UNDER_INVESTIGATION, Priority::P3_MEDIUM, 11, null, null, null, null, null, null, null, null, null, 11, $this->now, $this->now);

        $this->store->csatResponses = [
            ['service_center_id' => 1, 'rating' => 5],
            ['service_center_id' => 2, 'rating' => 4],
        ];

        // Kern-Repositories & ScopeService
        $this->scRepo       = $this->createServiceCenterRepo();
        $this->userRepo     = $this->createUserRepo();
        $this->roleRepo     = $this->createRoleRepo();
        $this->auditRepo    = $this->createAuditLogRepo();
        $this->auditLogger  = new AuditLoggerService($this->auditRepo, $this->clock);
        $this->scopeService = new ServiceCenterScopeService($this->scRepo, $this->userRepo);
        $this->ticketRepo   = $this->createTicketRepo();
        $this->slaRepo      = $this->createSlaRepo();
    }

    private function createServiceCenterRepo(): ServiceCenterRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter { return $this->s->serviceCenters[$id] ?? null; }
            public function findAll(): array { return array_values($this->s->serviceCenters); }
            public function findAllActive(): array {
                return array_values(array_filter($this->s->serviceCenters, static fn(ServiceCenter $sc): bool => $sc->isActive));
            }
            public function findDirectAgentUserIds(int $centerId): array {
                return array_values(array_map('intval', array_keys($this->s->directUsers[$centerId] ?? [])));
            }
            public function findDirectLeadUserIds(int $centerId): array {
                $out = [];
                foreach ($this->s->directUsers[$centerId] ?? [] as $uid => $r) {
                    if ($r === ServiceCenterMemberRole::LEAD) {
                        $out[] = (int) $uid;
                    }
                }
                return $out;
            }
            public function findDirectAgentOnlyUserIds(int $centerId): array {
                $out = [];
                foreach ($this->s->directUsers[$centerId] ?? [] as $uid => $r) {
                    if ($r === ServiceCenterMemberRole::AGENT) {
                        $out[] = (int) $uid;
                    }
                }
                return $out;
            }
            public function findAgentUserIds(int $centerId): array {
                $ids = $this->findDirectAgentUserIds($centerId);
                foreach ($this->s->centerGroups[$centerId] ?? [] as $g) {
                    if ($g->groupType === 'custom' && $g->customGroupId !== null) {
                        $ids = array_merge($ids, $this->s->customGroupMembers[$g->customGroupId] ?? []);
                    } elseif ($g->groupType === 'ldap' && $g->ldapGroupName !== null) {
                        foreach ($this->s->userLdapGroups as $uid => $gs) {
                            if (in_array($g->ldapGroupName, $gs, true)) {
                                $ids[] = (int) $uid;
                            }
                        }
                    }
                }
                return array_values(array_unique(array_map('intval', $ids)));
            }
            public function findLeadUserIds(int $centerId): array {
                $ids = $this->findDirectLeadUserIds($centerId);
                foreach ($this->s->centerGroups[$centerId] ?? [] as $g) {
                    if ($g->memberRole !== ServiceCenterMemberRole::LEAD) {
                        continue;
                    }
                    if ($g->groupType === 'custom' && $g->customGroupId !== null) {
                        $ids = array_merge($ids, $this->s->customGroupMembers[$g->customGroupId] ?? []);
                    } elseif ($g->groupType === 'ldap' && $g->ldapGroupName !== null) {
                        foreach ($this->s->userLdapGroups as $uid => $gs) {
                            if (in_array($g->ldapGroupName, $gs, true)) {
                                $ids[] = (int) $uid;
                            }
                        }
                    }
                }
                return array_values(array_unique(array_map('intval', $ids)));
            }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool {
                return in_array($userId, $this->findAgentUserIds($centerId), true);
            }
            public function isUserLeadOfCenter(int $centerId, int $userId): bool {
                return in_array($userId, $this->findLeadUserIds($centerId), true);
            }
            public function findCentersForUser(int $userId): array {
                $res = [];
                foreach ($this->s->serviceCenters as $sc) {
                    if ($sc->isActive && $this->isUserAssignedToCenter($sc->id, $userId)) {
                        $res[] = $sc;
                    }
                }
                return $res;
            }
            public function findLeadCentersForUser(int $userId): array {
                $res = [];
                foreach ($this->s->serviceCenters as $sc) {
                    if ($sc->isActive && $this->isUserLeadOfCenter($sc->id, $userId)) {
                        $res[] = $sc;
                    }
                }
                return $res;
            }
            public function findAssignedGroups(int $centerId): array {
                return $this->s->centerGroups[$centerId] ?? [];
            }
            public function syncAgentsForCenter(int $centerId, array $userIds, ?int $primaryUserId = null, array $leadUserIds = []): void {
                $map = [];
                foreach ($userIds as $uid) {
                    $map[(int) $uid] = ServiceCenterMemberRole::AGENT;
                }
                foreach ($leadUserIds as $uid) {
                    $map[(int) $uid] = ServiceCenterMemberRole::LEAD;
                }
                $this->s->directUsers[$centerId] = $map;
            }
            public function syncGroupsForCenter(int $centerId, array $customGroupIds, array $ldapGroupNames, array $leadCustomGroupIds = [], array $leadLdapGroupNames = []): void {
                $groups = [];
                $leadCg = array_flip(array_map('intval', $leadCustomGroupIds));
                $leadLg = array_flip(array_map('strtolower', $leadLdapGroupNames));
                $allCg = array_values(array_unique(array_merge(array_map('intval', $customGroupIds), array_map('intval', $leadCustomGroupIds))));
                $allLg = array_values(array_unique(array_merge($ldapGroupNames, $leadLdapGroupNames)));
                $id = 1;
                foreach ($allCg as $cgId) {
                    $groups[] = new ServiceCenterGroup(
                        id: $id++, serviceCenterId: $centerId, groupType: 'custom', customGroupId: $cgId,
                        customGroupName: $this->s->customGroups[$cgId]->name ?? null,
                        memberRole: isset($leadCg[$cgId]) ? ServiceCenterMemberRole::LEAD : ServiceCenterMemberRole::AGENT,
                    );
                }
                foreach ($allLg as $lg) {
                    $groups[] = new ServiceCenterGroup(
                        id: $id++, serviceCenterId: $centerId, groupType: 'ldap', ldapGroupName: $lg, ldapGroupDn: 'CN=' . $lg,
                        memberRole: isset($leadLg[strtolower($lg)]) ? ServiceCenterMemberRole::LEAD : ServiceCenterMemberRole::AGENT,
                    );
                }
                $this->s->centerGroups[$centerId] = $groups;
            }
        };
    }

    private function createUserRepo(): UserRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends UserRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->s->users[$id] ?? null; }
            public function findByUsername(string $username): ?User {
                foreach ($this->s->users as $u) {
                    if (strtolower($u->username) === strtolower($username)) {
                        return $u;
                    }
                }
                return null;
            }
            public function findByLdapGuid(string $guid): ?User {
                foreach ($this->s->users as $u) {
                    if ($u->ldapGuid === $guid) {
                        return $u;
                    }
                }
                return null;
            }
            public function findByEmail(string $email): ?User {
                foreach ($this->s->users as $u) {
                    if (strtolower($u->email) === strtolower($email)) {
                        return $u;
                    }
                }
                return null;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return $this->s->rolePermissions[$roleId] ?? [];
            }
            public function findAssignableStaff(): array {
                return array_values(array_filter($this->s->users, static fn(User $u): bool => $u->isActive && $u->role->isStaff()));
            }
            public function createLdapUser(string $username, string $email, string $firstName, string $lastName, ?string $department, ?string $phone, int $roleId, string $ldapGuid, string $ldapDn, DateTimeImmutable $nowUtc): int {
                $id   = ++$this->s->seq;
                $role = $this->s->roles[$roleId] ?? $this->s->roles[6];
                $this->s->users[$id] = new User(
                    id: $id, roleId: $role->id, role: $role->baseRole, roleName: $role->name,
                    username: $username, email: $email, passwordHash: 'ldap',
                    firstName: $firstName, lastName: $lastName, department: $department,
                    phone: $phone, isActive: true, isAnonymized: false, anonymizedAt: null,
                    failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
                    createdAt: $nowUtc, updatedAt: $nowUtc,
                    authSource: 'ldap', ldapDn: $ldapDn, ldapGuid: $ldapGuid,
                    roleSlug: $role->slug,
                );
                return $id;
            }
            public function updateLdapUserData(int $userId, string $email, string $firstName, string $lastName, ?string $department, ?string $phone, int $roleId, string $ldapDn, DateTimeImmutable $nowUtc): void {
                if (!isset($this->s->users[$userId])) return;
                $old  = $this->s->users[$userId];
                $role = $this->s->roles[$roleId] ?? $this->s->roles[$old->roleId];
                $this->s->users[$userId] = new User(
                    id: $old->id, roleId: $role->id, role: $role->baseRole, roleName: $role->name,
                    username: $old->username, email: $email, passwordHash: $old->passwordHash,
                    firstName: $firstName, lastName: $lastName, department: $department,
                    phone: $phone, isActive: true, isAnonymized: false, anonymizedAt: null,
                    failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: $old->lastLoginAt,
                    createdAt: $old->createdAt, updatedAt: $nowUtc,
                    authSource: 'ldap', ldapDn: $ldapDn, ldapGuid: $old->ldapGuid,
                    roleSlug: $role->slug,
                );
            }
            public function countActiveAdmins(): int { return 2; }
            public function findAllLdapUsers(): array {
                return array_values(array_filter($this->s->users, static fn(User $u): bool => $u->authSource === 'ldap'));
            }
            public function syncUserLdapGroups(int $userId, array $groups, DateTimeImmutable $nowUtc): void {
                $this->s->userLdapGroups[$userId] = array_values(array_map(static fn($g): string => is_array($g) ? (string) ($g['name'] ?? '') : (string) $g, $groups));
            }
        };
    }

    private function createRoleRepo(): RoleRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends RoleRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return $this->s->roles[$id] ?? null; }
            public function findAll(): array { return array_values($this->s->roles); }
            public function getRolePermissionIds(int $roleId): array { return []; }
            public function findDualControlPermissionsByRoleId(int $roleId): array { return []; }
        };
    }

    private function createAuditLogRepo(): AuditLogRepository
    {
        $store = $this->store;
        $now   = $this->now;
        return new class($this->pdo, $store, $now) extends AuditLogRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->s->audits[] = $dto;
                return count($this->s->audits);
            }
            public function findByFilter(AuditLogFilterDto $filter): array {
                $result = [];
                foreach ($this->s->audits as $idx => $dto) {
                    if ($filter->entityType !== null && $dto->entityType !== $filter->entityType) {
                        continue;
                    }
                    if ($filter->entityId !== null && $dto->entityId !== $filter->entityId) {
                        continue;
                    }
                    $result[] = new AuditLog(
                        id:            $idx + 1,
                        actorUserId:   $dto->actorUserId,
                        actorUsername: 'actor',
                        actorFullName: 'Test Akteur',
                        entityType:    $dto->entityType,
                        entityId:      $dto->entityId,
                        action:        $dto->action,
                        oldValues:     $dto->oldValues,
                        newValues:     $dto->newValues,
                        ipAddress:     $dto->ipAddress,
                        userAgent:     $dto->userAgent,
                        createdAt:     $this->now,
                    );
                }
                return $result;
            }
        };
    }

    private function createTicketRepo(): TicketRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends TicketRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $this->s->tickets[$id] ?? null; }
            public function findCatalogItemById(int $id): ?ServiceCatalogItem { return $this->s->templates[$id] ?? null; }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array { return []; }
            public function findAttachmentsByTicketId(int $ticketId, bool $includeInternal): array { return []; }
            public function findOpenTicketsForSlaCheck(): array {
                return array_values(array_filter($this->s->tickets, static fn(Ticket $t): bool => $t->resolutionDueAt !== null && !$t->isSlaExempt));
            }
            public function markSlaWarningSent(int $ticketId, DateTimeImmutable $nowUtc): void {}
            public function markSlaBreached(int $ticketId, DateTimeImmutable $nowUtc): void {}
            public function addComment(int $ticketId, ?int $userId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int { return ++$this->s->seq; }
            public function updatePriorityAndSlaWithOptimisticLock(int $ticketId, Impact $impact, Urgency $urgency, Priority $priority, ?int $slaProfileId, ?DateTimeImmutable $firstResponseDueAtUtc, ?DateTimeImmutable $resolutionDueAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc, bool $isSlaExempt = false): bool {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null || $t->version !== $expectedVersion) return false;
                $this->s->tickets[$ticketId] = new Ticket(
                    id: $t->id, ticketNumber: $t->ticketNumber, type: $t->type, catalogItemId: $t->catalogItemId, catalogItemName: $t->catalogItemName,
                    requesterId: $t->requesterId, requesterName: $t->requesterName, requesterDepartment: $t->requesterDepartment,
                    assignedAgentId: $t->assignedAgentId, assignedAgentName: $t->assignedAgentName, masterTicketId: $t->masterTicketId,
                    title: $t->title, description: $t->description, category: $t->category, status: $t->status,
                    impact: $impact, urgency: $urgency, priority: $priority, customFields: $t->customFields, resolutionSummary: $t->resolutionSummary,
                    version: $expectedVersion + 1, resolvedAt: $t->resolvedAt, closedAt: $t->closedAt, createdAt: $t->createdAt, updatedAt: $nowUtc,
                    slaProfileId: $slaProfileId, firstResponseDueAt: $firstResponseDueAtUtc, resolutionDueAt: $resolutionDueAtUtc,
                    isSlaExempt: $isSlaExempt, serviceCenterId: $t->serviceCenterId,
                );
                return true;
            }
        };
    }

    private function createSlaRepo(): SlaRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends SlaRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findActiveProfileByPriority(Priority $priority): ?SlaProfile { return $this->s->slaProfiles[$priority->value] ?? null; }
            public function findProfileById(int $id): ?SlaProfile {
                foreach ($this->s->slaProfiles as $p) {
                    if ($p->id === $id) return $p;
                }
                return null;
            }
            public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array { return []; }
            public function findPausesByTicketId(int $ticketId): array { return []; }
            public function findSubtasksByTicketId(int $ticketId): array { return []; }
            public function findPriorityMatrix(): array { return []; }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int {
                $this->s->queuedMails[] = $dto;
                return count($this->s->queuedMails);
            }
        };
    }

    private function createCannedResponseRepo(): CannedResponseRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends CannedResponseRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?CannedResponse { return $this->s->cannedResponses[$id] ?? null; }
            public function findByShortcut(string $shortcut, ?int $serviceCenterId = null): ?CannedResponse { return null; }
            public function insert(?int $serviceCenterId, string $category, string $title, ?string $shortcut, string $content, bool $isActive, int $createdByUserId, DateTimeImmutable $nowUtc): int {
                $id = ++$this->s->seq;
                $this->s->cannedResponses[$id] = new CannedResponse($id, $serviceCenterId, $category, $title, $shortcut, $content, $isActive, $createdByUserId, $nowUtc, $nowUtc);
                return $id;
            }
        };
    }

    private function createTicketMacroRepo(): TicketMacroRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends TicketMacroRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?TicketMacro { return $this->s->macros[$id] ?? null; }
            public function insertMacro(?int $serviceCenterId, string $name, ?string $description, bool $isActive, int $createdByUserId, DateTimeImmutable $nowUtc): int {
                $id = ++$this->s->seq;
                $this->s->macros[$id] = new TicketMacro($id, $serviceCenterId, $name, $description, $isActive, $createdByUserId, $nowUtc, $nowUtc, []);
                return $id;
            }
            public function replaceActionsForMacro(int $macroId, array $actions): void {
                if (!isset($this->s->macros[$macroId])) return;
                $m = $this->s->macros[$macroId];
                $list = [];
                foreach ($actions as $i => $a) {
                    $list[] = new TicketMacroAction($i + 1, $macroId, $a->actionType, $a->actionValue, $i + 1);
                }
                $this->s->macros[$macroId] = new TicketMacro($m->id, $m->serviceCenterId, $m->name, $m->description, $m->isActive, $m->createdByUserId, $m->createdAt, $m->updatedAt, $list);
            }
        };
    }

    private function createServiceCatalogRepo(): ServiceCatalogRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends ServiceCatalogRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCatalogItem { return $this->s->templates[$id] ?? null; }
            public function findBySlug(string $slug): ?ServiceCatalogItem {
                foreach ($this->s->templates as $t) {
                    if ($t->slug === $slug) return $t;
                }
                return null;
            }
            public function insert(ServiceCatalogItem $item): int {
                $id = ++$this->s->seq;
                $this->s->templates[$id] = new ServiceCatalogItem(
                    id: $id, slug: $item->slug, name: $item->name, category: $item->category, description: $item->description,
                    formSchema: $item->formSchema, defaultImpact: $item->defaultImpact, defaultUrgency: $item->defaultUrgency,
                    defaultPriority: $item->defaultPriority, requiresApproval: $item->requiresApproval, isActive: $item->isActive,
                    createdAt: $item->createdAt, updatedAt: $item->updatedAt, templateType: $item->templateType,
                    defaultTitlePrefix: $item->defaultTitlePrefix, defaultDescriptionTemplate: $item->defaultDescriptionTemplate,
                    isPublic: $item->isPublic, sortOrder: $item->sortOrder, defaultServiceCenterId: $item->defaultServiceCenterId,
                );
                return $id;
            }
            public function update(ServiceCatalogItem $item): void {
                $this->s->templates[$item->id] = $item;
            }
        };
    }

    private function createStatusPageRepo(): StatusPageRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends StatusPageRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findServiceById(int $id): ?MonitoredService { return $this->s->services[$id] ?? null; }
            public function insertService(SaveMonitoredServiceDto $dto, DateTimeImmutable $now): int {
                $id = ++$this->s->seq;
                $this->s->services[$id] = new MonitoredService($id, $dto->serviceCenterId, $dto->name, $dto->description, $dto->currentStatus, $dto->ciId, $dto->displayOrder, $dto->isVisiblePublic, $now, $now);
                return $id;
            }
            public function insertBroadcast(SaveBroadcastDto $dto, DateTimeImmutable $now): int {
                $id = ++$this->s->seq;
                $this->s->broadcasts[$id] = new ServiceIncidentBroadcast($id, $dto->serviceId, $dto->title, $dto->message, $dto->severity, $dto->status, $dto->startTime, $dto->endTime, $dto->pauseSla, $dto->showBannerInPortal, $dto->userId, $now, $now);
                return $id;
            }
            public function findBroadcastById(int $id): ?ServiceIncidentBroadcast { return $this->s->broadcasts[$id] ?? null; }
        };
    }

    private function createMajorIncidentRepo(): MajorIncidentRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends MajorIncidentRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?MajorIncident { return $this->s->majorIncidents[$id] ?? null; }
            public function findByTicketId(int $ticketId): ?MajorIncident {
                foreach ($this->s->majorIncidents as $mi) {
                    if ($mi->ticketId === $ticketId) return $mi;
                }
                return null;
            }
            public function insert(int $ticketId, int $commanderUserId, string $businessImpact, ?string $bridgeUrl, ?DateTimeImmutable $nextBroadcastDueAt, DateTimeImmutable $now): int {
                $id = ++$this->s->seq;
                $this->s->majorIncidents[$id] = new MajorIncident($id, $ticketId, $commanderUserId, $bridgeUrl, $businessImpact, MajorIncidentStatus::ACTIVE, $now, null, null, $nextBroadcastDueAt, null, $now, $now);
                return $id;
            }
            public function addResponder(int $majorIncidentId, int $userId, MIMResponderRole $role, DateTimeImmutable $now): int { return ++$this->s->seq; }
            public function findResponders(int $majorIncidentId): array { return []; }
            public function findResponder(int $majorIncidentId, int $userId): ?MajorIncidentResponder { return null; }
            public function updateNextBroadcastDue(int $id, ?DateTimeImmutable $nextDue, DateTimeImmutable $now): bool { return true; }
            public function updatePir(int $id, string $pirSummary, DateTimeImmutable $now): bool { return true; }
            public function updateStatus(int $id, MajorIncidentStatus $status, ?DateTimeImmutable $mitigatedAt, ?DateTimeImmutable $resolvedAt, ?DateTimeImmutable $nextBroadcastDue, DateTimeImmutable $now): bool {
                $mi = $this->s->majorIncidents[$id] ?? null;
                if ($mi === null) return false;
                $this->s->majorIncidents[$id] = new MajorIncident($mi->id, $mi->ticketId, $mi->commanderUserId, $mi->bridgeUrl, $mi->businessImpact, $status, $mi->startedAt, $mitigatedAt ?? $mi->mitigatedAt, $resolvedAt ?? $mi->resolvedAt, $nextBroadcastDue, $mi->pirSummary, $mi->createdAt, $now);
                return true;
            }
        };
    }

    private function createMajorIncidentTimelineRepo(): MajorIncidentTimelineRepository
    {
        return new class($this->pdo) extends MajorIncidentTimelineRepository {
            /** @var array<int, \App\Models\MajorIncidentTimelineEntry> */
            private array $entries = [];
            private int $nextId = 1;
            public function insertEntry(int $majorIncidentId, int $userId, MajorIncidentEventType $eventType, string $message, bool $isPinned, DateTimeImmutable $now): int {
                $id = $this->nextId++;
                $this->entries[$id] = new \App\Models\MajorIncidentTimelineEntry($id, $majorIncidentId, $userId, $eventType, $message, $isPinned, $now);
                return $id;
            }
            public function findEntryById(int $entryId): ?\App\Models\MajorIncidentTimelineEntry {
                return $this->entries[$entryId] ?? null;
            }
            public function findByIncidentId(int $majorIncidentId, bool $pinnedOnly = false, string $sort = 'pinned_first'): array {
                return array_values(array_filter($this->entries, static fn($e): bool => $e->majorIncidentId === $majorIncidentId));
            }
        };
    }

    private function createProblemRepo(): ProblemRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends ProblemRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?Problem { return $this->s->problems[$id] ?? null; }
            public function update(int $id, array $fields, DateTimeImmutable $now): bool {
                $p = $this->s->problems[$id] ?? null;
                if ($p === null) return false;
                $newStatus = isset($fields['status'])
                    ? ($fields['status'] instanceof ProblemStatus ? $fields['status'] : ProblemStatus::from((string) $fields['status']))
                    : $p->status;
                $this->s->problems[$id] = new Problem(
                    $p->id, $p->problemNumber, $p->serviceCenterId, $p->title, $p->description,
                    $newStatus, $p->priority, $p->assignedUserId, $p->rootCause, $p->fiveWhys,
                    $p->workaround, $p->workaroundPublishedAt,
                    isset($fields['resolution']) ? (string) $fields['resolution'] : $p->resolution,
                    $p->resolvedAt, $p->closedAt, $p->kedbArticleId, $p->changeTicketId,
                    $p->createdByUserId, $p->createdAt, $now
                );
                return true;
            }
        };
    }

    private function createProblemLinkRepo(): ProblemLinkRepository
    {
        return new class($this->pdo) extends ProblemLinkRepository {
            public function findLinkedTickets(int $problemId): array { return []; }
        };
    }

    private function createCsatRepo(): CsatRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends CsatRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function getMetrics(CsatReportFilterDto $filter, ?array $allowedServiceCenterIds = null): CsatMetricsDto {
                $matching = array_filter($this->s->csatResponses, static function (array $r) use ($allowedServiceCenterIds): bool {
                    if ($allowedServiceCenterIds === null) return true;
                    return in_array($r['service_center_id'], $allowedServiceCenterIds, true);
                });
                $count = count($matching);
                $avg   = $count > 0 ? array_sum(array_column($matching, 'rating')) / $count : 0.0;
                return new CsatMetricsDto(
                    totalInvitations: $count, totalResponses: $count, responseRatePercent: $count > 0 ? 100.0 : 0.0,
                    averageRating: $avg, positiveRatePercent: $count > 0 ? 100.0 : 0.0, netCsatScore: $count > 0 ? 100.0 : 0.0,
                    ratingBreakdown: [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => $count],
                );
            }
        };
    }

    private function createCmdbRepo(): CmdbRepository
    {
        $store = $this->store;
        $now   = $this->now;
        return new class($this->pdo, $store, $now) extends CmdbRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function nextApprovalStepNumber(int $ticketId): int { return count($this->s->approvals) + 1; }
            public function findApprovalById(int $id): ?TicketApproval { return $this->s->approvals[$id] ?? null; }
            public function findApprovalsByTicketId(int $ticketId): array {
                return array_values(array_filter($this->s->approvals, static fn(TicketApproval $a): bool => $a->ticketId === $ticketId));
            }
            public function findAssetsByTicketId(int $ticketId): array { return []; }
            public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array { return []; }
            public function insertAdhocApproval(int $ticketId, int $stepNumber, ?int $approverId, string $roleSlug, ApprovalStatus $status, string $approverSource, ?int $deputyUserId, ?int $positionId, ?int $customGroupId, ?string $ldapGroupName, string $title, string $requestReason, int $requestedByUserId, int $requiredApprovalsCount = 1, bool $confidentialAcknowledged = false, ?DateTimeImmutable $createdAtUtc = null): int {
                $id = ++$this->s->seq;
                $this->s->approvals[$id] = new TicketApproval(
                    id: $id, ticketId: $ticketId, stepNumber: $stepNumber, approverId: $approverId, approverName: null,
                    roleSlug: $roleSlug, status: $status, comment: null, decidedAt: null,
                    createdAt: $createdAtUtc ?? $this->now, approverSource: $approverSource,
                    deputyUserId: $deputyUserId, positionId: $positionId, customGroupId: $customGroupId, ldapGroupName: $ldapGroupName,
                    isAdhoc: true, title: $title, requestReason: $requestReason, requestedByUserId: $requestedByUserId,
                    requiredApprovalsCount: $requiredApprovalsCount, approvedVotesCount: 0, confidentialAcknowledged: $confidentialAcknowledged,
                );
                return $id;
            }
        };
    }

    private function createWorkflowRepo(): WorkflowRepository
    {
        return new class($this->pdo) extends WorkflowRepository {
            public function findStepsByTicketId(int $ticketId): array { return []; }
        };
    }

    private function createUserDeputyRepo(): UserDeputyRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends UserDeputyRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function isDeputyFor(int $principalUserId, int $deputyUserId, ?DateTimeImmutable $date = null): bool {
                $checkDate = $date ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
                foreach ($this->s->deputies as $d) {
                    if ($d->userId === $principalUserId && $d->deputyUserId === $deputyUserId && $d->isCurrentlyValid($checkDate)) {
                        return true;
                    }
                }
                return false;
            }
            public function findDeputiesForUser(int $userId, bool $onlyActive = true): array {
                return array_values(array_filter($this->s->deputies, static fn(UserDeputy $d): bool => $d->userId === $userId && (!$onlyActive || $d->isActive)));
            }
            public function findPrincipalsForDeputy(int $deputyUserId, bool $onlyActive = true): array {
                return array_values(array_filter($this->s->deputies, static fn(UserDeputy $d): bool => $d->deputyUserId === $deputyUserId && (!$onlyActive || $d->isActive)));
            }
        };
    }

    private function createCustomGroupRepo(): CustomGroupRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends CustomGroupRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findMemberUserIds(int $groupId): array { return $this->s->customGroupMembers[$groupId] ?? []; }
        };
    }

    private function createLdapConfigRepo(): LdapConfigRepository
    {
        $now = $this->now;
        return new class($this->pdo, $now) extends LdapConfigRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findConfig(): ?LdapConfig {
                return new LdapConfig(
                    id: 1, isEnabled: true, serverName: 'Corp AD', host: 'ldap.corp.local', port: 389,
                    encryption: LdapEncryption::NONE, verifyCert: false, caCertPath: null, bindDn: null, bindPasswordEncrypted: null,
                    baseDn: 'DC=corp', userSearchFilter: '(uid={username})', userSyncFilter: '(objectClass=person)',
                    groupBaseDn: null, groupSearchFilter: '(objectClass=group)', groupMemberAttribute: 'memberOf',
                    attributeMapping: ['username' => 'uid', 'email' => 'mail', 'first_name' => 'givenName', 'last_name' => 'sn'],
                    defaultRoleId: 6, jitProvisioning: true, syncOnLogin: true, deactivateMissingUsers: false,
                    lastSyncAt: null, lastSyncStatus: null, lastSyncMessage: null,
                    createdAt: $this->now, updatedAt: $this->now,
                );
            }
            public function updateSyncStatus(int $id, LdapSyncStatus $status, ?string $message, DateTimeImmutable $syncedAt): void {}
        };
    }

    private function createLdapGroupMappingRepo(): LdapGroupMappingRepository
    {
        $store = $this->store;
        $now   = $this->now;
        return new class($this->pdo, $store, $now) extends LdapGroupMappingRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findAll(): array { return array_values($this->s->ldapMappings); }
            public function findAllByConfigId(int $configId): array { return array_values($this->s->ldapMappings); }
            public function findById(int $id): ?LdapGroupMapping { return $this->s->ldapMappings[$id] ?? null; }
            public function save(SaveLdapGroupMappingDto $dto, ?int $existingId = null): LdapGroupMapping {
                $id = $existingId ?? (++$this->s->seq);
                $m  = new LdapGroupMapping($id, $dto->ldapConfigId, $dto->groupDn, $dto->groupName, $dto->targetRoleId, $dto->targetServiceCenterId, $dto->priority, $this->now, $this->now, null, null, $dto->targetMemberRole);
                $this->s->ldapMappings[$id] = $m;
                return $m;
            }
        };
    }

    private function createChangeWorkflowRepo(): ChangeWorkflowRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends ChangeWorkflowRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function insertApproval(int $changeId, int $stepOrder, string $stepName, ?string $approverRole, ?int $approverId, ?string $approverSource, ?string $approverSourceRef, ?int $deputyUserId, ApprovalStatus $status, DateTimeImmutable $now): int {
                $id = ++$this->s->seq;
                $this->s->changeApprovals[$id] = new ChangeApproval($id, $changeId, $stepOrder, $stepName, $approverRole, $approverId, null, $approverSource, $approverSourceRef, $deputyUserId, null, $status, null, null, null, null, $now);
                return $id;
            }
            public function findApprovalsByChangeId(int $changeId): array {
                return array_values(array_filter($this->s->changeApprovals, static fn(ChangeApproval $a): bool => $a->changeId === $changeId));
            }
            public function findUserIdsByRoleSlug(string $roleSlug): array { return []; }
        };
    }

    private function createChangeManagementRepo(): ChangeManagementRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends ChangeManagementRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findById(int $id): ?ChangeRequest { return $this->s->changes[$id] ?? null; }
        };
    }

    private function createMailCenterProfileRepo(): MailCenterProfileRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends MailCenterProfileRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function findByServiceCenterId(int $serviceCenterId): ?MailCenterProfile {
                return $this->s->mailProfiles[$serviceCenterId] ?? null;
            }
        };
    }

    private function createNotificationPrefRepo(): NotificationPreferenceRepository
    {
        $store = $this->store;
        return new class($this->pdo, $store) extends NotificationPreferenceRepository {
            public function __construct(PDO $pdo, private F095MemoryStore $s) { parent::__construct($pdo); }
            public function isEmailEnabled(int $userId, string $eventKey): ?bool {
                $k = $userId . ':' . $eventKey;
                return array_key_exists($k, $this->s->notificationPrefs) ? $this->s->notificationPrefs[$k] : null;
            }
            public function findByUserId(int $userId): array {
                $map = [];
                foreach ($this->s->notificationPrefs as $k => $v) {
                    [$uid, $ev] = explode(':', $k, 2);
                    if ((int) $uid === $userId) {
                        $map[$ev] = $v;
                    }
                }
                return $map;
            }
        };
    }

    private function makeUser(int $id, int $roleId, UserRole $role, string $roleSlug, string $username, string $email, string $first, string $last, bool $active, string $locale = 'de'): User
    {
        return new User(
            id: $id, roleId: $roleId, role: $role, roleName: $role->label(),
            username: $username, email: $email, passwordHash: 'x',
            firstName: $first, lastName: $last, department: 'IT', phone: null,
            isActive: $active, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $this->now, updatedAt: $this->now,
            roleSlug: $roleSlug, locale: $locale,
        );
    }

    private function cloneUserLocale(User $u, string $locale): User
    {
        return $this->makeUser($u->id, $u->roleId, $u->role, $u->roleSlug, $u->username, $u->email, $u->firstName, $u->lastName, $u->isActive, $locale);
    }

    private function makeTicket(int $id, string $number, int $scId, ?int $assignedAgentId, int $requesterId, DateTimeImmutable $createdAt, ?DateTimeImmutable $firstResponseDueAt, ?DateTimeImmutable $resolutionDueAt): Ticket
    {
        return new Ticket(
            id: $id, ticketNumber: $number, type: TicketType::INCIDENT, catalogItemId: null, catalogItemName: null,
            requesterId: $requesterId, requesterName: 'Max Melder', requesterDepartment: 'IT',
            assignedAgentId: $assignedAgentId, assignedAgentName: null, masterTicketId: null,
            title: 'Ticket ' . $number, description: 'Beschreibung', category: 'Allgemein',
            status: TicketStatus::IN_PROGRESS, impact: Impact::MEDIUM, urgency: Urgency::MEDIUM, priority: Priority::P3_MEDIUM,
            customFields: null, resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
            createdAt: $createdAt, updatedAt: $createdAt, slaProfileId: 3,
            firstResponseDueAt: $firstResponseDueAt, resolutionDueAt: $resolutionDueAt,
            isSlaExempt: false, serviceCenterId: $scId,
        );
    }

    private function makeDummyProcurement(int $id, int $scId, int $requesterId): AppProcurementRequest
    {
        return new AppProcurementRequest(
            id: $id, requestNumber: 'APP-2026-00' . $id, blueprintId: 1, title: 'Neue Fachanwendung',
            applicationName: 'Acme App', vendorName: 'Acme GmbH', targetVersion: null,
            deploymentModel: ApplicationDeploymentModel::SAAS, status: ProcurementStatus::IN_REVIEW,
            currentStageKey: 'review', requesterUserId: $requesterId, businessOwnerUserId: null,
            technicalOwnerUserId: null, serviceCenterId: $scId, costCenter: null,
            estimatedUsersCount: null, estimatedOneTimeCost: null, estimatedAnnualCost: null,
            currency: 'EUR', intakeData: [], blueprintSnapshot: [], finalDecisionSummary: null,
            compiledConditionsText: null, linkedCmdbCiId: null, linkedContractId: null,
            linkedLicenseId: null, linkedChangeTicketId: null, finalPdfStoragePath: null,
            finalPdfSha256: null, submittedAt: $this->now, completedAt: null,
            createdAt: $this->now, updatedAt: $this->now,
        );
    }

    // =========================================================================
    // Assertion Helpers
    // =========================================================================

    private function assertTrue(bool $cond, string $msg): void
    {
        $this->assertions++;
        if (!$cond) {
            throw new RuntimeException("Assertion fehlgeschlagen (expected true): {$msg}");
        }
    }

    private function assertFalse(bool $cond, string $msg): void
    {
        $this->assertions++;
        if ($cond) {
            throw new RuntimeException("Assertion fehlgeschlagen (expected false): {$msg}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion fehlgeschlagen ({$msg}): erwartet " . var_export($expected, true) . ', erhalten ' . var_export($actual, true)
            );
        }
    }

    private function assertNull(mixed $actual, string $msg): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion fehlgeschlagen ({$msg}): erwartet null, erhalten " . var_export($actual, true));
        }
    }

    private function assertNotNull(mixed $actual, string $msg): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen ({$msg}): erwartet non-null, erhalten null");
        }
    }

    /** @param class-string<\Throwable> $expectedClass */
    private function assertThrows(string $expectedClass, callable $fn, string $msg): void
    {
        $this->assertions++;
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $expectedClass) {
                return;
            }
            throw new RuntimeException(
                "Assertion fehlgeschlagen ({$msg}): erwartet {$expectedClass}, erhalten " . $e::class . ': ' . $e->getMessage()
            );
        }
        throw new RuntimeException("Assertion fehlgeschlagen ({$msg}): erwartet Exception {$expectedClass}, aber keine Exception geworfen.");
    }
}
