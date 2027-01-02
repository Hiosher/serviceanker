<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\EventDispatcher;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\SystemClock;
use App\DTOs\AssignTicketDto;
use App\DTOs\CreateChangeRequestDto;
use App\DTOs\CreateUserRequestDto;
use App\DTOs\Macro\ExecuteMacroDto;
use App\DTOs\RequestEntitlementDto;
use App\DTOs\ResetFailedLoginAttemptsDto;
use App\DTOs\SendTicketEmailDto;
use App\DTOs\UpdateChangeRequestDto;
use App\DTOs\UpdateUserDto;
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\ImportMode;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\MacroActionType;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ChangeRequest;
use App\Models\ConfigurationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmProvisioningQueueItem;
use App\Models\IrmUserEntitlement;
use App\Models\LdapConfig;
use App\Models\LdapUserRecord;
use App\Models\OrgPosition;
use App\Models\Role;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketMacro;
use App\Models\TicketMacroAction;
use App\Models\User;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CannedResponseRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ImportJobRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketEmailRepository;
use App\Repositories\TicketMacroRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Repositories\VulnerabilityFindingRepository;
use App\Repositories\WebhookRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\AuthService;
use App\Services\CannedResponseService;
use App\Services\ChangeManagementService;
use App\Services\GlobalSearchService;
use App\Services\ImportExport\IrmImportExportHandler;
use App\Services\IrmProvisioningService;
use App\Services\IrmService;
use App\Services\LdapAuthService;
use App\Services\LdapClientService;
use App\Services\MacroExecutionService;
use App\Services\MajorIncidentService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use App\Services\SmtpQueueService;
use App\Services\TicketEmailService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use App\Services\UserService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use ReflectionMethod;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\Wave2FakeStatement')) {
    final class Wave2FakeStatement extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows;
        private int $cursor = 0;
        private int $affected;
        /** @var ?callable */
        private $onExecute;

        /** @param list<array<string, mixed>> $rows */
        public function __construct(array $rows = [], int $affected = 1, ?callable $onExecute = null)
        {
            $this->rows = array_values($rows);
            $this->affected = $affected;
            $this->onExecute = $onExecute;
        }

        public function execute(?array $params = null): bool
        {
            if ($this->onExecute !== null) {
                $res = ($this->onExecute)($params ?? []);
                if (is_array($res)) {
                    $this->rows = array_values($res);
                }
            }
            $this->cursor = 0;
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            return $this->rows[$this->cursor++] ?? false;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, ...$args): array
        {
            if ($mode === PDO::FETCH_COLUMN) {
                $col = (int) ($args[0] ?? 0);
                return array_map(static fn(array $r): mixed => array_values($r)[$col] ?? null, $this->rows);
            }
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            $row = $this->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return false;
            }
            $vals = array_values($row);
            return $vals[$column] ?? false;
        }

        public function rowCount(): int { return $this->affected; }
    }
}

if (!class_exists('Tests\Unit\Wave2CapturingPdo')) {
    final class Wave2CapturingPdo extends PDO
    {
        /** @var list<array{sql: string, params: array<string|int, mixed>}> */
        public array $executed = [];
        /** @var ?callable */
        public $handler = null;
        private bool $inTx = false;

        public function __construct(?callable $handler = null) { $this->handler = $handler; }
        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function getAttribute(int $attribute): mixed { return 'mysql'; }
        public function lastInsertId(?string $name = null): string|false { return '1'; }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $this->executed[] = ['sql' => $query, 'params' => []];
            if ($this->handler !== null) {
                $res = ($this->handler)($query, []);
                if ($res instanceof PDOStatement) { return $res; }
                if (is_array($res)) { return new Wave2FakeStatement($res); }
            }
            return new Wave2FakeStatement([]);
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $pdo = $this;
            $handler = $this->handler;
            return new Wave2FakeStatement([], 1, static function (array $params) use ($pdo, $query, $handler): array {
                $pdo->executed[] = ['sql' => $query, 'params' => $params];
                if ($handler !== null) {
                    $res = $handler($query, $params);
                    if (is_array($res)) { return $res; }
                }
                return [];
            });
        }
    }
}

/**
 * Sicherheits-Regressionstests für Welle 2 des Sicherheits-Audits (Phase 4):
 * SA-H01 bis SA-H08, SA-H10, SA-H12, SA-H13, SA-H16 bis SA-H19.
 */
final class SecurityAuditPhase4Wave2Test
{
    private int $assertions = 0;
    private string $rootDir;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        $this->now = new DateTimeImmutable('2026-10-17 12:00:00', new DateTimeZone('UTC'));
    }

    public function runAll(): void
    {
        echo "⏳ Starte Regressionstests für Sicherheits-Audit Welle 2...\n";

        $this->testSaH01UserDelegationParityAndFailClosed();
        $this->testSaH02LdapBlocksNonLdapAccountTakeover();
        $this->testSaH03AuthControllerMfaPendingLifecycleHardening();
        $this->testSaH04ApprovalBlocksIrmBeneficiaryAndPositionHolders();
        $this->testSaH05IrmRequestIdorAndValidation();
        $this->testSaH06IrmProvisioningRetryBlocksCompletedReplay();
        $this->testSaH07DataManagementDomainIsolation();
        $this->testSaH08IrmImportPrivilegeAndIntegrityHardening();
        $this->testSaH10WebhookConfidentialIsolation();
        $this->testSaH12AndH13VulnerabilityIsolationAndCampaignHardening();
        $this->testSaH16CannedResponsesAndMacrosScopedWhenNull();
        $this->testSaH17GlobalSearchProcurementExcludesGateDecideAndDrafts();
        $this->testSaH18ChangeCabPostApprovalFreezeAndFastTrack();
        $this->testSaH19TicketInternalLeakAndWorkflowBypasses();

        echo "✅ [OK] SecurityAuditPhase4Wave2Test: Alle {$this->assertions} Assertions bestanden.\n";
    }

    private function makeUser(int $id, int $roleId, UserRole $role, string $roleSlug, string $username, string $authSource = 'local', bool $active = true): User
    {
        return new User(
            id: $id, roleId: $roleId, role: $role, roleName: ucfirst($roleSlug),
            username: $username, email: "{$username}@example.org", passwordHash: 'hash_' . $username,
            firstName: ucfirst($username), lastName: 'Test', department: 'IT', phone: null,
            isActive: $active, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 5, lockedUntil: $this->now->modify('+10 minutes'), lastLoginAt: null,
            createdAt: $this->now, updatedAt: $this->now, authSource: $authSource, roleSlug: $roleSlug,
        );
    }

    private function testSaH01UserDelegationParityAndFailClosed(): void
    {
        $pdo = new Wave2CapturingPdo();
        $actor = $this->makeUser(10, 2, UserRole::AGENT, 'helpdesk_mgr', 'mgr');
        $target = $this->makeUser(11, 3, UserRole::AGENT, 'sec_agent', 'sec');
        $adminTarget = $this->makeUser(1, 1, UserRole::ADMIN, 'admin', 'admin1');
        $users = [10 => $actor, 11 => $target, 1 => $adminTarget];

        $rolePerms = [
            1 => ['system.settings', 'user.manage'],
            2 => ['user.manage', 'ticket.work'],
            3 => ['ticket.work', 'vulnerability.manage'], // enthält Recht, das actor NICHT hat!
            4 => ['ticket.create'],
        ];
        $roles = [
            2 => new Role(2, 'helpdesk_mgr', 'Helpdesk Manager', null, false, UserRole::AGENT, $this->now, $rolePerms[2]),
            3 => new Role(3, 'sec_agent', 'Sec Agent', null, false, UserRole::AGENT, $this->now, $rolePerms[3]),
            4 => new Role(4, 'requester', 'Melder', null, true, UserRole::REQUESTER, $this->now, $rolePerms[4]),
        ];

        $userRepo = new class($pdo, $users, $rolePerms) extends UserRepository {
            public function __construct(PDO $pdo, private array $u, private array $rp) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->u[$id] ?? null; }
            public function existsByUsernameOrEmailExceptUser(string $username, string $email, int $excludeUserId): bool { return false; }
            public function existsByUsernameOrEmail(string $username, string $email): bool { return false; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->rp[$roleId] ?? []; }
        };
        $roleRepo = new class($pdo, $roles, $rolePerms) extends RoleRepository {
            public function __construct(PDO $pdo, private array $r, private array $rp) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return $this->r[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->rp[$roleId] ?? []; }
        };
        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock());
        $userService = new UserService($pdo, $userRepo, $roleRepo, $auditLogger, new SystemClock());

        // 1. Nicht-Admin darf kein Konto bearbeiten, das fremde Berechtigungen (vulnerability.manage) trägt
        $blockedHigherExisting = false;
        try {
            $userService->updateUser(new UpdateUserDto(
                userId: 11, username: 'sec', email: 'sec@example.org', firstName: 'Sec', lastName: 'Test',
                roleId: 4, department: '', phone: '', newPassword: null, mustChangePassword: false,
                actorUserId: 10, ipAddress: '127.0.0.1', userAgent: 'Test',
                actorBaseRole: UserRole::AGENT, actorPermissions: ['user.manage', 'ticket.work'],
            ));
        } catch (AuthorizationException) {
            $blockedHigherExisting = true;
        }
        $this->assertTrue($blockedHigherExisting, 'SA-H01: Delegierter User-Manager darf Konto mit fremden Berechtigungen nicht bearbeiten');

        // 2. Nicht-Admin darf eigene Rolle nicht selbst ändern
        $blockedSelfRole = false;
        try {
            $userService->updateUser(new UpdateUserDto(
                userId: 10, username: 'mgr', email: 'mgr@example.org', firstName: 'Mgr', lastName: 'Test',
                roleId: 4, department: '', phone: '', newPassword: null, mustChangePassword: false,
                actorUserId: 10, ipAddress: '127.0.0.1', userAgent: 'Test',
                actorBaseRole: UserRole::AGENT, actorPermissions: ['user.manage', 'ticket.work'],
            ));
        } catch (AuthorizationException) {
            $blockedSelfRole = true;
        }
        $this->assertTrue($blockedSelfRole, 'SA-H01: Nicht-Admin darf seine eigene Rolle nicht selbst ändern');

        // 3. resetFailedLoginAttempts blockiert Nicht-Admin bei Admin-Konto
        $blockedReset = false;
        try {
            $userService->resetFailedLoginAttempts(new ResetFailedLoginAttemptsDto(
                userId: 1, actorUserId: 10, ipAddress: '127.0.0.1', userAgent: 'Test',
                actorBaseRole: UserRole::AGENT, actorPermissions: ['user.manage'],
            ));
        } catch (AuthorizationException) {
            $blockedReset = true;
        }
        $this->assertTrue($blockedReset, 'SA-H01: resetFailedLoginAttempts blockiert Nicht-Admin auf privilegiertem Konto');

        // 4. AuthService::createUser blockiert Neuanlage mit Zielrolle außerhalb der eigenen Rechte
        $authService = new AuthService($pdo, $userRepo, $auditLogger, new SystemClock());
        $blockedCreate = false;
        try {
            $authService->createUser(new CreateUserRequestDto(
                username: 'new.sec', email: 'newsec@example.org', plainPassword: 'Password123!',
                firstName: 'New', lastName: 'Sec', role: UserRole::AGENT, department: 'IT', phone: '',
                actorUserId: 10, ipAddress: '127.0.0.1', userAgent: 'Test', roleId: 3,
                actorBaseRole: UserRole::AGENT, actorPermissions: ['user.manage', 'ticket.work'],
            ));
        } catch (AuthorizationException) {
            $blockedCreate = true;
        }
        $this->assertTrue($blockedCreate, 'SA-H01: AuthService::createUser blockiert Vergabe fremder Rechte durch Nicht-Admin');
    }

    private function testSaH02LdapBlocksNonLdapAccountTakeover(): void
    {
        $pdo = new Wave2CapturingPdo();
        $localUser = $this->makeUser(5, 4, UserRole::REQUESTER, 'requester', 'bob.local', 'local');

        $config = new LdapConfig(
            id: 1, isEnabled: true, serverName: 'DC', host: 'dc.example.org', port: 636,
            encryption: \App\Enums\LdapEncryption::LDAPS, verifyCert: true, caCertPath: null,
            bindDn: 'cn=svc', bindPasswordEncrypted: null, baseDn: 'dc=example,dc=org',
            userSearchFilter: '(sAMAccountName=%s)', userSyncFilter: '(objectClass=user)',
            groupBaseDn: null, groupSearchFilter: '(objectClass=group)', groupMemberAttribute: 'memberOf',
            attributeMapping: [], defaultRoleId: 4, jitProvisioning: true, syncOnLogin: true,
            deactivateMissingUsers: false, lastSyncAt: null, lastSyncStatus: null, lastSyncMessage: null,
            createdAt: $this->now, updatedAt: $this->now,
        );
        $cfgRepo = new class($pdo, $config) extends LdapConfigRepository {
            public function __construct(PDO $pdo, private LdapConfig $c) { parent::__construct($pdo); }
            public function findConfig(): ?LdapConfig { return $this->c; }
        };
        $mapRepo = new class($pdo) extends LdapGroupMappingRepository {
            public function findAllByConfigId(int $configId): array { return []; }
        };
        $userRepo = new class($pdo, $localUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findByLdapGuid(string $guid): ?User { return null; }
            public function findByUsername(string $username): ?User { return null; }
            public function findByEmail(string $email): ?User { return $email === $this->u->email ? $this->u : null; }
        };
        $roleRepo = new class($pdo, $this->now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $n) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return new Role(4, 'requester', 'Melder', null, true, UserRole::REQUESTER, $this->n, ['ticket.create']); }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.create']; }
        };

        $client = new LdapClientService();
        LdapClientService::setMockHandler(static function (string $method): mixed {
            if ($method === 'authenticate') { return true; }
            if ($method === 'findUserByUsername') {
                return new LdapUserRecord('guid-1', 'cn=bob', 'bob.ad', 'bob.local@example.org', 'Bob', 'AD', null, null, [], true);
            }
            return null;
        });

        try {
            $svc = new LdapAuthService($pdo, $cfgRepo, $mapRepo, $userRepo, new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()), $client, new SystemClock(), $roleRepo);
            $blocked = false;
            try {
                $svc->attemptLdapLogin('bob.ad', 'Pass123!', '127.0.0.1', 'Test');
            } catch (ValidationException) {
                $blocked = true;
            }
            $this->assertTrue($blocked, 'SA-H02: LDAP-Login übernimmt bestehendes lokales Konto (authSource=local) NICHT');
        } finally {
            LdapClientService::setMockHandler(null);
        }
    }

    private function testSaH03AuthControllerMfaPendingLifecycleHardening(): void
    {
        $src = (string) file_get_contents($this->rootDir . '/app/Controllers/AuthController.php');
        $this->assertTrue(str_contains($src, 'MFA_PENDING_TTL_SECONDS = 300'), 'SA-H03: MFA-Pending hat 300s TTL');
        $this->assertTrue(str_contains($src, "mfa_pending_password_sig"), 'SA-H03: MFA-Pending bindet an Passwort-Signatur');
        $this->assertTrue(str_contains($src, "if (Session::has('user_id'))"), 'SA-H03: Eingeloggte Session wird von /auth/mfa weggeleitet');
        $this->assertTrue(substr_count($src, '$this->clearMfaPendingState()') >= 8, 'SA-H03: MFA-Pending-State wird in allen Login-/Session-Übergängen geleert');
    }

    private function testSaH04ApprovalBlocksIrmBeneficiaryAndPositionHolders(): void
    {
        $pdo = new Wave2CapturingPdo(static function (string $sql): array {
            if (str_contains($sql, 'irm_user_entitlements')) {
                return [['user_id' => 77]];
            }
            return [];
        });
        $mockIrmRepo = new class($pdo, $this->now) extends IrmRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $n) { parent::__construct($pdo); }
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array {
                return $positionId === 50 ? [
                    new UserPosition(1, 66, 50, true, '2026-01-01', null, $this->n),
                ] : [];
            }
        };
        $svc = new ApprovalWorkflowService(
            pdo:             $pdo,
            cmdbRepository:  new CmdbRepository($pdo),
            ticketRepository:new TicketRepository($pdo),
            auditLogger:     new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()),
            clock:           new SystemClock(),
            irmRepository:   $mockIrmRepo,
        );
        $ticket = new Ticket(
            id: 10, ticketNumber: 'SRQ-10', type: TicketType::SERVICE_REQUEST, catalogItemId: null,
            catalogItemName: null, requesterId: 5, requesterName: 'Colleague', requesterDepartment: 'IT',
            assignedAgentId: null, assignedAgentName: null, masterTicketId: null, title: 'IRM Access',
            description: 'Access', category: 'IRM', status: TicketStatus::NEW, impact: Impact::LOW,
            urgency: Urgency::LOW, priority: Priority::P4_LOW,
            customFields: ['target_user_id' => 55, 'target_position_id' => 50],
            resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
            createdAt: $this->now, updatedAt: $this->now, serviceCenterId: 1,
        );

        $ref = new ReflectionMethod($svc, 'getBlockedRequesterUserIds');
        $ref->setAccessible(true);
        $blocked = $ref->invoke($svc, $ticket);

        $this->assertTrue(in_array(5, $blocked, true), 'SA-H04: Antragsteller blockiert');
        $this->assertTrue(in_array(55, $blocked, true), 'SA-H04: Begünstigter target_user_id blockiert');
        $this->assertTrue(in_array(66, $blocked, true), 'SA-H04: Aktiver Inhaber der target_position_id blockiert');
        $this->assertTrue(in_array(77, $blocked, true), 'SA-H04: Verknüpfter irm_user_entitlements.user_id blockiert');
    }

    private function testSaH05IrmRequestIdorAndValidation(): void
    {
        $pdo = new Wave2CapturingPdo();
        $inactiveEnt = new IrmEntitlement(10, 5, 'Old', 'old', null, IrmRiskLevel::LOW, false, IrmProvisioningType::MANUAL_TICKET, null, false, $this->now, $this->now);
        $activeEnt = new IrmEntitlement(11, 5, 'Active', 'act', null, IrmRiskLevel::LOW, false, IrmProvisioningType::MANUAL_TICKET, null, true, $this->now, $this->now);
        $inactivePos = new OrgPosition(20, 'Old Pos', 'OLD', null, null, null, false, $this->now, $this->now);
        $inactiveUser = $this->makeUser(30, 4, UserRole::REQUESTER, 'requester', 'gone', 'local', active: false);
        $ci = new ConfigurationItem(5, 'CI-5', 'ERP', \App\Enums\CiType::SOFTWARE, \App\Enums\CiStatus::cases()[0], null, null, null, null, null, $this->now, $this->now);

        $mockIrmRepo = new class($pdo, $inactiveEnt, $activeEnt, $inactivePos) extends IrmRepository {
            public function __construct(PDO $pdo, private IrmEntitlement $ie, private IrmEntitlement $ae, private OrgPosition $ip) { parent::__construct($pdo); }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $id === 10 ? $this->ie : ($id === 11 ? $this->ae : null); }
            public function findPositionById(int $id): ?OrgPosition { return $id === 20 ? $this->ip : null; }
            public function findUserPositions(int $userId, bool $onlyActive = true): array { return []; }
            public function findAllPositions(bool $onlyActive = false, ?int $limit = null, int $offset = 0): array { return []; }
        };
        $mockCmdbRepo = new class($pdo, $ci) extends CmdbRepository {
            public function __construct(PDO $pdo, private ConfigurationItem $ci) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $id === 5 ? $this->ci : null; }
        };
        $mockUserRepo = new class($pdo, $inactiveUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === 30 ? $this->u : null; }
        };
        $irmSvc = new IrmService($pdo, $mockIrmRepo, new TicketRepository($pdo), $mockCmdbRepo, $mockUserRepo, new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()), new SystemClock());

        // 1. Inaktive Berechtigung abweisen
        $threwEnt = false;
        try {
            $irmSvc->requestEntitlement(new RequestEntitlementDto(1, 30, 5, 10, 'permanent', null, 'Valid reason text'));
        } catch (ValidationException) { $threwEnt = true; }
        $this->assertTrue($threwEnt, 'SA-H05: Inaktive Berechtigung kann nicht beantragt werden');

        // 2. Ungültiges Ablaufdatum abweisen
        $threwDate = false;
        try {
            $irmSvc->requestEntitlement(new RequestEntitlementDto(1, 30, 5, 11, 'temporary', 'not-a-date', 'Valid reason text'));
        } catch (ValidationException) { $threwDate = true; }
        $this->assertTrue($threwDate, 'SA-H05: Ungültiges Datumsformat bei validUntil abgewiesen');

        // 3. Inaktive Stelle abweisen
        $threwPos = false;
        try {
            $irmSvc->requestEntitlement(new RequestEntitlementDto(1, null, 5, 11, 'permanent', null, 'Valid reason text', targetPositionId: 20, recipientType: 'position'));
        } catch (ValidationException) { $threwPos = true; }
        $this->assertTrue($threwPos, 'SA-H05: Inaktive Stelle abgewiesen');

        // 4. Inaktiver Benutzer abweisen
        $threwUser = false;
        try {
            $irmSvc->requestEntitlement(new RequestEntitlementDto(1, 30, 5, 11, 'permanent', null, 'Valid reason text', recipientType: 'user'));
        } catch (ValidationException) { $threwUser = true; }
        $this->assertTrue($threwUser, 'SA-H05: Inaktiver Benutzer abgewiesen');

        // 5. AccessRequestController::recipientEntitlements blockiert fremde User-ID für normalen Melder (HTTP 403)
        $ctrl = new \App\Controllers\Irm\AccessRequestController($irmSvc, $mockIrmRepo, $mockCmdbRepo, $mockUserRepo);
        $captured = null;
        $prevJson = Response::$jsonHandler;
        $prevSess = $_SESSION ?? [];
        $prevGet = $_GET;
        Response::$jsonHandler = static function (array $payload, int $status) use (&$captured): void {
            $captured = ['status' => $status, 'payload' => $payload];
            throw new RuntimeException('__JSON_CAPTURED__');
        };
        try {
            $_SESSION = ['user_id' => 9, 'role_slug' => 'requester', 'permissions' => ['irm.catalog.request']];
            $_GET = ['recipient_type' => 'user', 'recipient_id' => '99'];
            try {
                $ctrl->recipientEntitlements(new Request());
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__JSON_CAPTURED__') {
                    throw $e;
                }
            }
            $this->assertSame(403, $captured['status'] ?? 0, 'SA-H05: Fremder Benutzer liefert HTTP 403 statt Berechtigungs-Enumeration');
        } finally {
            Response::$jsonHandler = $prevJson;
            $_SESSION = $prevSess;
            $_GET = $prevGet;
        }
    }

    private function testSaH06IrmProvisioningRetryBlocksCompletedReplay(): void
    {
        $pdo = new Wave2CapturingPdo();
        $completedItem = new IrmProvisioningQueueItem(1, 10, IrmQueueAction::GRANT, IrmQueueStatus::COMPLETED, 1, null, $this->now, $this->now, $this->now);
        $failedRevokedItem = new IrmProvisioningQueueItem(2, 11, IrmQueueAction::GRANT, IrmQueueStatus::FAILED, 3, 'LDAP timeout', $this->now, null, $this->now);
        $failedValidItem = new IrmProvisioningQueueItem(3, 12, IrmQueueAction::GRANT, IrmQueueStatus::FAILED, 3, 'LDAP timeout', $this->now, null, $this->now);

        $ue11 = new IrmUserEntitlement(11, 5, 100, IrmAssignmentType::DIRECT_EXCEPTION, null, null, IrmEntitlementStatus::REVOKED, '2026-01-01', null, null, null, $this->now, $this->now);
        $ue12 = new IrmUserEntitlement(12, 5, 100, IrmAssignmentType::DIRECT_EXCEPTION, null, null, IrmEntitlementStatus::PENDING_PROVISIONING, '2026-01-01', null, null, null, $this->now, $this->now);

        $retriedIds = [];
        $mockIrmRepo = new class($pdo, [1 => $completedItem, 2 => $failedRevokedItem, 3 => $failedValidItem], [11 => $ue11, 12 => $ue12], $retriedIds) extends IrmRepository {
            public function __construct(PDO $pdo, private array $q, private array $ue, public array &$retried) { parent::__construct($pdo); }
            public function findQueueItemById(int $id): ?IrmProvisioningQueueItem { return $this->q[$id] ?? null; }
            public function findUserEntitlementById(int $id): ?IrmUserEntitlement { return $this->ue[$id] ?? null; }
            public function retryQueueItem(int $id, ?DateTimeImmutable $nowUtc = null): int { $this->retried[] = $id; return 1; }
        };

        $svc = new IrmProvisioningService(
            pdo:              $pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: new TicketRepository($pdo),
            auditLogger:      new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()),
            clock:            new SystemClock(),
        );

        // 1. Abgeschlossener Job darf NICHT erneut gestartet werden
        $blockedCompleted = false;
        try { $svc->retryFailedJob(1, 1); } catch (ValidationException) { $blockedCompleted = true; }
        $this->assertTrue($blockedCompleted, 'SA-H06: Replay abgeschlossener Provisionierungsjobs blockiert');

        // 2. Fehlgeschlagener Job mit bereits entzogenem Entitlement darf NICHT erneut gestartet werden
        $blockedRevoked = false;
        try { $svc->retryFailedJob(2, 1); } catch (ValidationException) { $blockedRevoked = true; }
        $this->assertTrue($blockedRevoked, 'SA-H06: Retry bei bereits widerrufenem Entitlement blockiert');

        // 3. Gültiger fehlgeschlagener Job wird retried & auditiert
        $svc->retryFailedJob(3, 1, '10.0.0.1', 'UA');
        $this->assertSame([3], $retriedIds, 'SA-H06: Gültiger fehlgeschlagener Job wird erfolgreich erneut eingereiht');
        $auditFound = false;
        foreach ($pdo->executed as $q) {
            if (str_contains($q['sql'], 'audit_logs') && ($q['params'][':action'] ?? '') === 'irm_provisioning_retried') {
                $auditFound = true;
            }
        }
        $this->assertTrue($auditFound, 'SA-H06: Retry schreibt Audit-Log-Eintrag irm_provisioning_retried');
    }

    private function testSaH07DataManagementDomainIsolation(): void
    {
        $pdo = new Wave2CapturingPdo();
        $repo = new ImportJobRepository($pdo);
        $repo->findAll(null, 50, 0, ['cmdb']);
        $this->assertTrue(str_contains($pdo->executed[0]['sql'], 'j.domain IN (:ad_0)'), 'SA-H07: ImportJobRepository filtert findAll nach allowedDomains');
        $this->assertSame('cmdb', $pdo->executed[0]['params'][':ad_0'] ?? null, 'SA-H07: allowedDomains Parameter ist cmdb');

        $pdo->executed = [];
        $repo->countAll(null, []);
        $this->assertTrue(str_contains($pdo->executed[0]['sql'], 'AND 1 = 0'), 'SA-H07: Leere allowedDomains erzwingen Fail-Closed 1 = 0');

        $ctrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/DataManagementController.php');
        $this->assertTrue(str_contains($ctrlSrc, '$this->assertCanAccessHistoryDomain($request, $job->domain, $job->entityType);'), 'SA-H07: downloadSourceFile & downloadErrorFile prüfen Domänen- und Zielobjektberechtigung');
        $apiSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/DataManagementApiController.php');
        $this->assertTrue(
            str_contains($apiSrc, '$this->canAccessEntity($domain, $entityType, $action)')
            && str_contains($apiSrc, 'getAllowedEntitiesForCurrentUser($domain, $action)'),
            'SA-H07: DataManagementApiController prüft Domänen- und Zielobjektberechtigung'
        );
    }

    private function testSaH08IrmImportPrivilegeAndIntegrityHardening(): void
    {
        $pdo = new Wave2CapturingPdo(static function (string $sql, array $params): array {
            if (str_contains($sql, 'FROM `configuration_items`')) {
                return [['id' => 42]];
            }
            if (str_contains($sql, 'FROM `irm_entitlements`') && str_contains($sql, '`ci_id` = :ci_id')) {
                return [['id' => 99]];
            }
            if (str_contains($sql, 'SELECT `ci_id` FROM `irm_entitlements`')) {
                return [['ci_id' => 7]]; // anderes CI als 42!
            }
            if (str_contains($sql, 'FROM `org_positions`') && str_contains($sql, '`code` = :code')) {
                return [['id' => 10]];
            }
            if (str_contains($sql, 'SELECT `supervisor_position_id` FROM `org_positions`')) {
                return [['supervisor_position_id' => 10]]; // Zyklus!
            }
            return [];
        });

        $handler = new IrmImportExportHandler($pdo, new AuditLogRepository($pdo), new SystemClock());
        $handler->setCanManageTechnicalProvisioning(false);

        // 1. Nicht-privilegierter Importer darf kein ldap_group / provisioning_target setzen
        $resTech = $handler->validateRow('irm_entitlement', [
            'identifier'          => 'ad_admin',
            'name'                => 'AD Admin',
            'ci_name'             => 'CoreAD',
            'provisioning_type'   => 'ldap_group',
            'provisioning_target' => 'CN=Domain Admins,DC=corp',
        ], 'identifier', ImportMode::INSERT_ONLY);
        $this->assertFalse($resTech->isValid, 'SA-H08: data.irm.import ohne irm.entitlements.manage blockiert ldap_group und provisioning_target');

        // 2. Teil-Update darf ungemappte risk_level/provisioning_type NICHT überschreiben und ci_id-Wechsel blockieren
        $handler->setCanManageTechnicalProvisioning(true);
        $resUpdate = $handler->validateRow('irm_entitlement', [
            'identifier' => 'sap_read',
            'name'       => 'SAP Read Updated',
            'ci_name'    => 'CoreAD',
        ], 'identifier', ImportMode::UPDATE_ONLY);
        $this->assertFalse($resUpdate->isValid, 'SA-H08: CI-Umhängung bestehender Berechtigung (ci_id 7 -> 42) wird blockiert');
        $this->assertFalse(array_key_exists('risk_level', $resUpdate->normalizedData), 'SA-H08: Ungemapptes risk_level wird beim Update nicht auf low zurückgesetzt');

        // 3. Zyklische / Selbst-Referenz bei supervisor_position_code blockiert
        $resCycle = $handler->validateRow('org_position', [
            'code'                     => 'POS-10',
            'name'                     => 'Self Cycle',
            'supervisor_position_code' => 'POS-10',
        ], 'code', ImportMode::UPDATE_ONLY);
        $this->assertFalse($resCycle->isValid, 'SA-H08: Selbstreferenz bei supervisor_position_id blockiert');
    }

    private function testSaH10WebhookConfidentialIsolation(): void
    {
        $pdo = new Wave2CapturingPdo();
        $repo = new WebhookRepository($pdo);
        $repo->findActiveSubscriptionsForEvent('ticket.created', 3);
        $sql = $pdo->executed[0]['sql'] ?? '';
        $this->assertTrue(str_contains($sql, 'sc_evt.`is_confidential` = 1'), 'SA-H10: Globale Webhooks werden für vertrauliche Service-Center im SQL ausgeschlossen');

        // MajorIncidentService::isTicketInConfidentialCenter arbeitet im catch-Block Fail-Closed
        $brokenScRepo = new class($pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter { throw new RuntimeException('DB down'); }
        };
        $miSvc = (new \ReflectionClass(MajorIncidentService::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(MajorIncidentService::class, 'serviceCenterRepository');
        $prop->setAccessible(true);
        $prop->setValue($miSvc, $brokenScRepo);
        $refConf = new ReflectionMethod(MajorIncidentService::class, 'isTicketInConfidentialCenter');
        $refConf->setAccessible(true);
        $this->assertTrue((bool) $refConf->invoke($miSvc, 5), 'SA-H10: MajorIncidentService::isTicketInConfidentialCenter ist im Fehlerfall Fail-Closed (true)');
    }

    private function testSaH12AndH13VulnerabilityIsolationAndCampaignHardening(): void
    {
        $pdo = new Wave2CapturingPdo();
        $repo = new VulnerabilityFindingRepository($pdo);
        $params = [];
        $clause = $repo->buildAccessScopeClause([1], [50, 51], $params);
        $this->assertTrue(str_contains($clause, 'sc_conf.`is_confidential` = 1'), 'SA-H12: ownedCiIds-Zweig schließt vertrauliche Service-Center aus');

        $pdo->executed = [];
        $repo->findByAdvisoryId(12, [1], [50]);
        $this->assertTrue(str_contains($pdo->executed[0]['sql'], 'sc_conf.`is_confidential` = 1'), 'SA-H12: findByAdvisoryId wendet Access-Scope-Klausel an');

        $ctrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/VulnerabilityController.php');
        $this->assertTrue(str_contains($ctrlSrc, '$this->findingRepository->findByAdvisoryId($advisory->id, $allowedSc, $ownedCis)'), 'SA-H12: showAdvisory übergibt SC-/CI-Scope');
        $this->assertTrue(str_contains($ctrlSrc, '$this->accessService->assertCanManageServiceCenter($finding->serviceCenterId, $userId, $roleSlug, $perms)'), 'SA-H13: createCampaign prüft Quell-SC jedes Findings');
        $this->assertTrue(str_contains($ctrlSrc, "Session::hasPermission('change.create')"), 'SA-H13: createCampaignChange prüft change.create');
    }

    private function testSaH16CannedResponsesAndMacrosScopedWhenNull(): void
    {
        $pdo = new Wave2CapturingPdo();
        $crRepo = new CannedResponseRepository($pdo);
        $crRepo->findActiveForServiceCenter(null, null, [1, 2]);
        $this->assertTrue(str_contains($pdo->executed[0]['sql'], 'cr.`service_center_id` IN (:cr_asc_0, :cr_asc_1)'), 'SA-H16: CannedResponseRepository filtert nach allowedServiceCenterIds wenn serviceCenterId=null');

        $pdo->executed = [];
        $tmRepo = new TicketMacroRepository($pdo);
        $tmRepo->findActiveForServiceCenter(null, [1]);
        $this->assertTrue(str_contains($pdo->executed[0]['sql'], 'm.`service_center_id` IN (:tm_asc_0)'), 'SA-H16: TicketMacroRepository filtert nach allowedServiceCenterIds wenn serviceCenterId=null');
    }

    private function testSaH17GlobalSearchProcurementExcludesGateDecideAndDrafts(): void
    {
        $pdo = new Wave2CapturingPdo();
        $svc = new GlobalSearchService($pdo);
        $ref = new ReflectionMethod($svc, 'canViewAllProcurement');
        $ref->setAccessible(true);
        $this->assertFalse((bool) $ref->invoke($svc, 'reviewer', ['procurement.gate.decide']), 'SA-H17: procurement.gate.decide gewährt KEINE globale Beschaffungssuche');
        $this->assertTrue((bool) $ref->invoke($svc, 'manager', ['procurement.view.all']), 'SA-H17: procurement.view.all behält globale Suche');

        $src = (string) file_get_contents($this->rootDir . '/app/Services/GlobalSearchService.php');
        $this->assertTrue(str_contains($src, "(r.status <> 'draft' OR r.requester_user_id = :proc_draft_uid)"), 'SA-H17: Fremde Entwürfe werden für Nicht-Manager ausgefiltert');
    }

    private function testSaH18ChangeCabPostApprovalFreezeAndFastTrack(): void
    {
        $pdo = new Wave2CapturingPdo(static function (string $sql): array {
            if (str_contains($sql, 'FROM `users`')) {
                return [['slug' => 'agent', 'base_role' => 'agent', 'role_id' => 2, 'is_active' => 1, 'is_anonymized' => 0]];
            }
            if (str_contains($sql, 'FROM `role_permissions`')) {
                return [['cnt' => 0]];
            }
            return [];
        });

        $scheduledChange = new ChangeRequest(
            id: 50, changeNumber: 'CHG-2026-0050', templateId: null, serviceCenterId: 1,
            requesterId: 10, assignedUserId: 10, title: 'DB Upgrade', description: 'Upgrade',
            changeCategory: ChangeCategory::UPDATE, targetType: ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId: null, riskLevel: ChangeRiskLevel::LOW, impact: Impact::LOW,
            urgency: Urgency::LOW, priority: Priority::P4_LOW, changePhase: ChangePhase::SCHEDULED,
            isEmergencyFastTrack: false, emergencyJustification: null,
            plannedStartAt: $this->now->modify('+1 day'), plannedEndAt: $this->now->modify('+2 days'),
            actualStartAt: null, actualEndAt: null, requiresDowntime: false, estimatedDowntimeMinutes: 0,
            implementationPlan: 'Step 1', rollbackPlan: 'Rollback 1', testPlan: null, communicationPlan: null,
            customFields: null, publishMaintenanceWindow: false, monitoredServiceId: null, broadcastId: null,
            relatedProblemId: null, relatedKnownErrorId: null, pirSummary: null, outcome: null,
            pirCompletedByUserId: null, pirCompletedAt: null, createdAt: $this->now, updatedAt: $this->now,
        );

        $mockChangeRepo = new class($pdo, $scheduledChange) extends ChangeManagementRepository {
            public function __construct(PDO $pdo, private ChangeRequest $c) { parent::__construct($pdo); }
            public function findById(int $id): ?ChangeRequest { return $id === 50 ? $this->c : null; }
            public function findLinkedAssetIds(int $changeId): array { return [10]; }
        };
        $clock = new SystemClock();
        $svc = new ChangeManagementService(
            pdo:                $pdo,
            changeRepository:   $mockChangeRepo,
            cmdbRepository:     new CmdbRepository($pdo),
            auditLogRepository: new AuditLogRepository($pdo),
            priorityMatrix:     new PriorityMatrixService(new SlaCalculatorService($clock, new SlaRepository($pdo)), $clock),
            clock:              $clock,
        );

        // 1. Nach CAB-Freigabe (SCHEDULED) darf risk_level nicht hochgestuft werden
        $blockedRiskEdit = false;
        try {
            $svc->updateChange(new UpdateChangeRequestDto(
                changeId: 50, actorUserId: 10, title: 'DB Upgrade', description: 'Upgrade',
                changeCategory: ChangeCategory::UPDATE, targetType: ChangeTargetType::CMDB_ASSETS,
                affectedCiIds: [10], deploymentTypeId: null, riskLevel: ChangeRiskLevel::CRITICAL,
                impact: Impact::LOW, urgency: Urgency::LOW,
                plannedStartAt: $this->now->modify('+1 day'), plannedEndAt: $this->now->modify('+2 days'),
                requiresDowntime: false, estimatedDowntimeMinutes: 0,
                implementationPlan: 'Step 1', rollbackPlan: 'Rollback 1',
            ));
        } catch (ValidationException) { $blockedRiskEdit = true; }
        $this->assertTrue($blockedRiskEdit, 'SA-H18: Risiko-Änderung nach CAB-Freigabe (SCHEDULED) wird blockiert');

        // 2. Agent ohne change.approve_emergency/change.manage darf keinen Emergency Fast-Track anlegen
        $blockedFastTrack = false;
        try {
            $svc->createChange(new CreateChangeRequestDto(
                requesterId: 10, requesterRoleSlug: 'agent', title: 'Emergency Hack', description: 'Desc',
                changeCategory: ChangeCategory::UPDATE, targetType: ChangeTargetType::CMDB_ASSETS,
                affectedCiIds: [10], deploymentTypeId: null, riskLevel: ChangeRiskLevel::CRITICAL,
                impact: Impact::HIGH, urgency: Urgency::HIGH,
                plannedStartAt: $this->now->modify('+1 hour'), plannedEndAt: $this->now->modify('+2 hours'),
                requiresDowntime: false, estimatedDowntimeMinutes: 0,
                implementationPlan: 'Plan', rollbackPlan: 'Back',
                serviceCenterId: 1, isEmergencyFastTrack: true, emergencyJustification: 'Urgent',
            ));
        } catch (AuthorizationException) { $blockedFastTrack = true; }
        $this->assertTrue($blockedFastTrack, 'SA-H18: Emergency Fast-Track ohne change.approve_emergency/change.manage wird im Service blockiert');
    }

    private function testSaH19TicketInternalLeakAndWorkflowBypasses(): void
    {
        $pdo = new Wave2CapturingPdo(static function (string $sql): array {
            if (str_contains($sql, 'FROM `ticket_approvals`')) {
                return [['cnt' => 1]]; // offene Genehmigung!
            }
            return [];
        });

        // Agent #20 ist Mitglied in SC #1, aber Melder eines Tickets in SC #2 (nicht-vertraulich)
        $agentInSc1 = $this->makeUser(20, 2, UserRole::AGENT, 'agent', 'agent.sc1');
        $ticketInSc2 = new Ticket(
            id: 200, ticketNumber: 'INC-200', type: TicketType::INCIDENT, catalogItemId: null,
            catalogItemName: null, requesterId: 20, requesterName: 'Agent SC1', requesterDepartment: 'IT',
            assignedAgentId: null, assignedAgentName: null, masterTicketId: null, title: 'Eigenes Ticket in SC2',
            description: 'Details', category: 'IT', status: TicketStatus::IN_PROGRESS, impact: Impact::LOW,
            urgency: Urgency::LOW, priority: Priority::P4_LOW, customFields: null,
            resolutionSummary: 'Done', version: 1, resolvedAt: null, closedAt: null,
            createdAt: $this->now, updatedAt: $this->now, serviceCenterId: 2,
        );
        $internalAtt = new TicketAttachment(
            id: 500, ticketId: 200, commentId: 1, uploadedByUserId: 99, uploaderName: 'Agent SC2',
            originalFilename: 'internal_secret.pdf', storedUuidFilename: 'secret.pdf',
            mimeType: 'application/pdf', sizeBytes: 100, sha256Hash: str_repeat('a', 64),
            isInternal: true, createdAt: $this->now,
        );

        $mockTicketRepo = new class($pdo, $ticketInSc2, $internalAtt) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $t, private TicketAttachment $a) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $id === 200 ? $this->t : null; }
            public function findAttachmentById(int $id): ?TicketAttachment { return $id === 500 ? $this->a : null; }
        };
        $mockUserRepo = new class($pdo, $agentInSc1) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === 20 ? $this->u : null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.work', 'ticket.assign']; }
        };
        $mockScRepo = new class($pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter($id, 'sc' . $id, 'SC' . $id, 'SC ' . $id, null, null, null, false, true);
            }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool { return $centerId === 1 && $userId === 20; }
            public function isUserLeadOfCenter(int $centerId, int $userId): bool { return false; }
        };

        $slaRepo = new SlaRepository($pdo);
        $clock = new SystemClock();
        $slaCalc = new SlaCalculatorService($clock, $slaRepo);
        $ticketService = new TicketService(
            pdo:                     $pdo,
            ticketRepository:        $mockTicketRepo,
            userRepository:          $mockUserRepo,
            slaRepository:           $slaRepo,
            stateMachine:            new TicketStateMachine(),
            catalogValidator:        new \App\Services\ServiceCatalogValidator(),
            priorityMatrix:          new PriorityMatrixService($slaCalc, $clock),
            slaCalculator:           $slaCalc,
            attachmentService:       new AttachmentService($mockTicketRepo, $clock),
            auditLogger:             new AuditLoggerService(new AuditLogRepository($pdo), $clock),
            eventDispatcher:         new EventDispatcher(),
            clock:                   $clock,
            serviceCenterRepository: $mockScRepo,
        );

        // 1. Melder mit fremder Agentenrolle (SC #1) darf internen Anhang seines Tickets in SC #2 NICHT herunterladen
        $blockedInternalAtt = false;
        try {
            $ticketService->getAuthorizedAttachmentForDownload(200, 500, 20, UserRole::AGENT, true, 'agent');
        } catch (AuthorizationException) { $blockedInternalAtt = true; }
        $this->assertTrue($blockedInternalAtt, 'SA-H19: Fremder Agent (Melder) kann internen Anhang seines Tickets in anderem SC nicht herunterladen');

        // 2. Fremder Agent (SC #1) darf Ticket in SC #2 nicht per assignAgent übernehmen
        $blockedAssign = false;
        try {
            $ticketService->assignAgent(new AssignTicketDto(200, 20, 1, 20, UserRole::AGENT, '127.0.0.1', 'Test'));
        } catch (AuthorizationException) { $blockedAssign = true; }
        $this->assertTrue($blockedAssign, 'SA-H19: assignAgent blockiert Bearbeiter ohne Mitgliedschaft im Ticket-SC');

        // 3. TicketEmailService blockiert Statuswechsel auf RESOLVED bei offener Genehmigung
        $mailProfileRepo = new class($pdo) extends MailCenterProfileRepository {
            public function findByServiceCenterId(int $serviceCenterId): ?\App\Models\MailCenterProfile { return null; }
        };
        $mailAccRepo = new class($pdo) extends MailAccountRepository {
            public function findOutboundAccountForServiceCenter(int $serviceCenterId): ?\App\Models\MailAccount { return null; }
            public function findDefaultOutboundAccount(): ?\App\Models\MailAccount { return null; }
        };
        $mockScRepoMember = new class($pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter { return new ServiceCenter($id, 'sc' . $id, 'SC' . $id, 'SC ' . $id, null, null, null, false, true); }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool { return true; }
        };
        $emailSvc = new TicketEmailService(
            pdo:                         $pdo,
            ticketRepository:            $mockTicketRepo,
            ticketEmailRepository:       new TicketEmailRepository($pdo),
            auditLogRepository:          new AuditLogRepository($pdo),
            smtpQueueService:            new SmtpQueueService($slaRepo, $clock),
            ticketStateMachine:          new TicketStateMachine(),
            clock:                       $clock,
            mailCenterProfileRepository: $mailProfileRepo,
            mailAccountRepository:       $mailAccRepo,
            userRepository:              $mockUserRepo,
            serviceCenterRepository:     $mockScRepoMember,
        );
        $blockedApprovalClose = false;
        try {
            $emailSvc->sendEmail(new SendTicketEmailDto(
                ticketId: 200, authorId: 20, authorRole: UserRole::AGENT,
                recipientType: EmailRecipientType::REQUESTER, recipientEmail: 'cust@example.org',
                recipientName: 'Cust', ccEmails: null, subject: 'Done', body: 'Ticket solved',
                transitionStatus: TicketStatus::RESOLVED, attachment: null,
                ipAddress: '127.0.0.1', userAgent: 'Test', replyToEmailId: null, actionType: 'reply',
            ));
        } catch (ValidationException) { $blockedApprovalClose = true; }
        $this->assertTrue($blockedApprovalClose, 'SA-H19: TicketEmailService blockiert Auflösen/Schließen bei offenen Genehmigungen');

        // 4. TicketController::bulkAction prüft ticket.assign
        $tcSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/TicketController.php');
        $this->assertTrue(str_contains($tcSrc, "!Session::hasPermission('ticket.assign')"), 'SA-H19: TicketController::bulkAction prüft ticket.assign bei Massen-Zuweisung');
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
        $this->assertions++;
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf("Assertion fehlgeschlagen: %s (erwartet %s, erhalten %s)", $message, var_export($expected, true), var_export($actual, true)));
        }
        $this->assertions++;
    }
}
