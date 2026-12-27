<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\EventDispatcher;
use App\Core\Request;
use App\Core\Session;
use App\Core\UrlSafetyValidator;
use App\DTOs\Scim\CreateScimGroupMappingDto;
use App\DTOs\Database\GenerateDatabaseGrantsDto;
use App\DTOs\LinkBroadcastTicketDto;
use App\DTOs\Macro\ExecuteMacroDto;
use App\DTOs\OidcCallbackDto;
use App\DTOs\OidcDiscoveryDto;
use App\DTOs\Procurement\DelegateProcurementTestGateDto;
use App\DTOs\Procurement\ProcurementReportingFilterDto;
use App\DTOs\Procurement\ReassignProcurementGateDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ReportExportRequestDto;
use App\DTOs\SaveLdapConfigDto;
use App\DTOs\SaveMailAccountDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ApprovalStatus;
use App\Enums\CmdbProviderType;
use App\Enums\CmdbSyncMode;
use App\Enums\ExportFormat;
use App\Enums\Impact;
use App\Enums\LdapEncryption;
use App\Enums\MacroActionType;
use App\Enums\MailProviderType;
use App\Enums\ModuleRequestStatus;
use App\Enums\Priority;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\ReportType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\CmdbExternalConnector;
use App\Models\LdapConfig;
use App\Models\LlmConfiguration;
use App\Models\MailAccount;
use App\Models\OidcConfig;
use App\Models\Role;
use App\Models\ServiceCenter;
use App\Models\ServiceIncidentBroadcast;
use App\Models\Ticket;
use App\Models\TicketMacro;
use App\Models\TicketMacroAction;
use App\Models\User;
use App\Models\WebhookQueueItem;
use App\Models\WebhookSubscription;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AppProcurementTestCaseRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\OidcConfigRepository;
use App\Repositories\ReportingRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ScimMappingRepository;
use App\Repositories\ScimTokenRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketMacroRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Services\AiConfigurationService;
use App\Services\AppProcurementAccessService;
use App\Services\AppProcurementReportingService;
use App\Services\AppProcurementService;
use App\Services\AppProcurementTestService;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use App\Services\CannedResponseService;
use App\Services\Cmdb\IdoitJsonRpcAdapter;
use App\Services\Contracts\LdapClientInterface;
use App\Services\DatabaseGrantGeneratorService;
use App\Services\DatabaseMigrationService;
use App\Services\LdapSyncService;
use App\Services\Llm\OllamaClient;
use App\Services\MacroExecutionService;
use App\Services\MailAccountService;
use App\Services\ModuleManagementService;
use App\Services\OidcAuthService;
use App\Services\PriorityMatrixService;
use App\Services\ReportingService;
use App\Services\ScimProvisioningService;
use App\Services\SlaCalculatorService;
use App\Services\StatusPageService;
use App\Services\TicketAiAssistantService;
use App\Services\TicketStateMachine;
use App\Services\TotpService;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use PDOStatement;
use ReflectionMethod;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(Phase2RecordingPdoStatement::class)) {
    class Phase2RecordingPdoStatement extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows;
        private int $cursor = 0;

        /**
         * @param list<array<string, mixed>> $rows
         * @param list<mixed> $columnValues
         */
        public function __construct(
            private string $sql,
            private Phase2RecordingPdo $pdo,
            array $rows = [],
            private mixed $scalarResult = 0,
            private int $affectedRows = 1,
            private array $columnValues = [],
        ) {
            $this->rows = $rows;
        }

        public function execute(?array $params = null): bool
        {
            $this->pdo->executed[] = [
                'sql'    => $this->sql,
                'params' => $params ?? [],
            ];
            $this->cursor = 0;
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if ($this->cursor >= count($this->rows)) {
                return false;
            }
            return $this->rows[$this->cursor++];
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if ($mode === PDO::FETCH_COLUMN) {
                return $this->columnValues;
            }
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            return $this->scalarResult;
        }

        public function rowCount(): int
        {
            return $this->affectedRows;
        }
    }
}

if (!class_exists(Phase2RecordingPdo::class)) {
    class Phase2RecordingPdo extends PDO
    {
        /** @var list<array{sql: string, params: array<string|int, mixed>}> */
        public array $executed = [];
        public bool $inTx = false;
        public int $nextAffectedRows = 1;
        public mixed $nextScalarResult = 0;
        /** @var list<mixed> */
        public array $nextColumnValues = [];
        /** @var list<array<string, mixed>> */
        public array $nextRows = [];
        public bool $throwOnPrepare = false;

        public function __construct() {}

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            if ($this->throwOnPrepare) {
                throw new \PDOException('Simulated DB error');
            }
            return new Phase2RecordingPdoStatement(
                sql:          $query,
                pdo:          $this,
                rows:         $this->nextRows,
                scalarResult: $this->nextScalarResult,
                affectedRows: $this->nextAffectedRows,
                columnValues: $this->nextColumnValues,
            );
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            if ($this->throwOnPrepare) {
                throw new \PDOException('Simulated DB error');
            }
            $this->executed[] = ['sql' => $query, 'params' => []];
            return new Phase2RecordingPdoStatement(
                sql:          $query,
                pdo:          $this,
                rows:         $this->nextRows,
                scalarResult: $this->nextScalarResult,
                affectedRows: $this->nextAffectedRows,
                columnValues: $this->nextColumnValues,
            );
        }

        public function beginTransaction(): bool
        {
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return '101';
        }
    }
}

/**
 * Sicherheits-Regressionstests für Phase 2 des ServiceAnker Security-Audits:
 * - Block A: 4AP/Quorum (HIGH-01), Anti-Credential-Rebinding OIDC/LDAP (HIGH-07),
 *   SCIM/LDAP/OIDC Custom-4AP-Schutz (HIGH-08), MFA-Reset & Replay-Schutz (MED-03/MED-07),
 *   atomare 4AP-Statusübergänge (MED-07).
 * - Block B: Vertrauliche Service-Center-Isolation in Change Management (HIGH-02),
 *   App Procurement & Reporting (HIGH-04), Ticket-KI-Zusammenfassung (HIGH-05),
 *   CMDB & Broadcast-Linking (HIGH-09), Makro-Sperren & granulare Rechte (MED-05),
 *   Reporting Fail-Closed & Audit-IP (MED-06).
 * - Block C: Fail-Closed Crypto (HIGH-10), SSRF/Host/IMAP/MailAccount/Migration (HIGH-11/MED-12),
 *   SQL-Grants & DSN-Validierung & Fail-Closed DB (HIGH-12), OIDC JWK/UserInfo/HTTPS/Cookie (MED-13).
 */
final class SecurityAuditPhase2HardeningTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-12 10:00:00', new DateTimeZone('UTC'));
        $now = $this->now;
        $this->clock = new class($now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $fixed) {}
            public function now(): DateTimeImmutable { return $this->fixed; }
        };
    }

    public function runAll(): void
    {
        $this->testHigh01ProcurementReassignAndQuorumSql();
        $this->testHigh07AntiCredentialRebindingLdapAndOidc();
        $this->testHigh08ScimAndLdapCustomDualControlRoleProtection();
        $this->testMed03AndMed07TotpResetReplayAndAtomicTransitions();
        $this->testHigh02ChangeConfidentialScFiltering();
        $this->testHigh04ProcurementConfidentialScIsolation();
        $this->testHigh05AiSummaryBlocksRequester();
        $this->testHigh09CmdbTicketsAndStatusBroadcastConfidentialSc();
        $this->testMed05MacroPendingApprovalAndGranularPermissions();
        $this->testMed06ReportingFailClosedAndRealAuditIp();
        $this->testHigh10FailClosedDecryptionFallbacks();
        $this->testHigh11AndMed12SsrfHostMailAndMigrationValidation();
        $this->testHigh12SqlGrantsDsnAndFailClosedDb();
        $this->testMed13OidcJwkUserInfoHttpsAndEncryptedCookie();

        echo "✅ [OK] SecurityAuditPhase2HardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $cond, string $msg): void
    {
        $this->assertions++;
        if (!$cond) {
            throw new RuntimeException("Assertion failed: {$msg}");
        }
    }

    private function makeUser(int $id, int $roleId, UserRole $role, string $roleSlug, string $username): User
    {
        return new User(
            id:                  $id,
            roleId:              $roleId,
            role:                $role,
            roleName:            ucfirst($roleSlug),
            username:            $username,
            email:               "{$username}@example.test",
            passwordHash:        password_hash('SecretPass123!', PASSWORD_BCRYPT),
            firstName:           ucfirst($username),
            lastName:            'Test',
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $this->now,
            updatedAt:           $this->now,
            roleSlug:            $roleSlug,
        );
    }

    // =========================================================================
    // HIGH-01: App Procurement 4AP & Quorum
    // =========================================================================

    private function testHigh01ProcurementReassignAndQuorumSql(): void
    {
        $pdo = new Phase2RecordingPdo();
        $proc = new AppProcurementRequest(
            id: 50, requestNumber: 'APP#2026-12-12-0050', blueprintId: 1,
            title: 'TestApp', applicationName: 'TestApp', vendorName: 'Vendor',
            targetVersion: '1.0', deploymentModel: ApplicationDeploymentModel::SAAS,
            status: ProcurementStatus::IN_REVIEW, currentStageKey: 'stage_1',
            requesterUserId: 10, businessOwnerUserId: null, technicalOwnerUserId: null,
            serviceCenterId: 1, costCenter: null, estimatedUsersCount: 10,
            estimatedOneTimeCost: 0.0, estimatedAnnualCost: 1000.0, currency: 'EUR',
            intakeData: [], blueprintSnapshot: [], finalDecisionSummary: null,
            compiledConditionsText: null, linkedCmdbCiId: null, linkedContractId: null,
            linkedLicenseId: null, linkedChangeTicketId: null, finalPdfStoragePath: null,
            finalPdfSha256: null, submittedAt: $this->now, completedAt: null,
            createdAt: $this->now, updatedAt: $this->now,
        );
        $gate = new AppProcurementGateInstance(
            id: 500, procurementId: 50, stageKey: 'stage_1', stageTitle: 'Security',
            stageOrder: 1, gateKey: 'test_technical', gateTitle: 'Technischer Test',
            gateOrder: 1, dependsOnGateKeys: [], assigneeType: 'role', assigneeValue: 'security_officer',
            status: ProcurementGateStatus::PENDING, formSchema: [], formData: [],
            conditionsText: null, decisionComment: null, aiAssisted: false,
            aiSourceAttachmentIds: [], decidedByUserId: null, onBehalfOfUserId: null,
            activatedAt: $this->now, decidedAt: null, createdAt: $this->now, updatedAt: $this->now,
            requiredApprovalsCount: 2, approvalsReceivedCount: 0,
        );

        $procRepo = new class($pdo, $proc) extends AppProcurementRepository {
            public function __construct(PDO $pdo, private AppProcurementRequest $proc) { parent::__construct($pdo); }
            public function findById(int $id): ?AppProcurementRequest { return $id === $this->proc->id ? $this->proc : null; }
        };
        $gateRepo = new class($pdo, $gate) extends AppProcurementGateRepository {
            public function __construct(PDO $pdo, private AppProcurementGateInstance $gate) { parent::__construct($pdo); }
            public function findById(int $id): ?AppProcurementGateInstance { return $id === $this->gate->id ? $this->gate : null; }
        };
        $auditRepo = new class($pdo) extends AuditLogRepository {
            public function record(RecordAuditLogDto $dto): int { return 1; }
        };

        $procService = new AppProcurementService(
            pdo: $pdo,
            procurementRepository: $procRepo,
            gateRepository: $gateRepo,
            auditLogRepository: $auditRepo,
            clock: $this->clock,
        );

        // 1. Antragsteller darf fremdes Gate nicht umdelegieren
        $blockedSelf = false;
        try {
            $procService->reassignGate(new ReassignProcurementGateDto(50, 500, 10, 'role', 'agent'));
        } catch (ValidationException) {
            $blockedSelf = true;
        }
        $this->assert($blockedSelf, 'HIGH-01: Antragsteller darf fremdes Prüf-Gate nicht neu zuweisen');

        // 2. Unabhängiger Akteur darf Nicht-Requester-Gate nicht auf Typ 'requester' umbiegen
        $blockedToReq = false;
        try {
            $procService->reassignGate(new ReassignProcurementGateDto(50, 500, 99, 'requester', '10'));
        } catch (ValidationException) {
            $blockedToReq = true;
        }
        $this->assert($blockedToReq, 'HIGH-01: Prüf-Gate darf nicht auf assigneeType=requester umgebogen werden');

        // 3. Unabhängiger Akteur darf Nicht-Requester-Gate nicht auf user=<requesterId> umbiegen
        $blockedToReqUser = false;
        try {
            $procService->reassignGate(new ReassignProcurementGateDto(50, 500, 99, 'user', '10'));
        } catch (ValidationException) {
            $blockedToReqUser = true;
        }
        $this->assert($blockedToReqUser, 'HIGH-01: Prüf-Gate darf nicht auf user=<requesterId> umgebogen werden');

        // 4. AppProcurementTestService::delegateTestGate erzwingt dieselbe 4AP-Grenze
        $tcRepo = new class($pdo) extends AppProcurementTestCaseRepository {
            public function countByGateId(int $gateInstanceId): int { return 0; }
        };
        $testService = new AppProcurementTestService($pdo, $tcRepo, $gateRepo, $procRepo, $auditRepo, $this->clock);
        $blockedTestDelegate = false;
        try {
            $testService->delegateTestGate(new DelegateProcurementTestGateDto(50, 500, 'requester', '10', 'Test', 99));
        } catch (ValidationException) {
            $blockedTestDelegate = true;
        }
        $this->assert($blockedTestDelegate, 'HIGH-01: delegateTestGate blockiert Umbiegen auf requester');

        // 5. SQL-Prüfung: reopenGate leert alte Stimmen, hasUserVotedOnGate prüft on_behalf_of_user_id & reopened_at
        $realGateRepo = new AppProcurementGateRepository($pdo);
        $pdo->executed = [];
        $realGateRepo->reopenGate(500, 99, '2026-12-12 10:00:00.000');
        $this->assert(count($pdo->executed) === 2, 'HIGH-01: reopenGate führt DELETE votes + UPDATE gate aus');
        $this->assert(str_contains($pdo->executed[0]['sql'], 'DELETE FROM app_procurement_gate_votes'), 'HIGH-01: reopenGate löscht alte Zyklus-Stimmen');

        $pdo->executed = [];
        $realGateRepo->hasUserVotedOnGate(500, 77);
        $voteSql = $pdo->executed[0]['sql'] ?? '';
        $voteParams = $pdo->executed[0]['params'] ?? [];
        $this->assert(str_contains($voteSql, 'v.on_behalf_of_user_id = :uid_behalf'), 'HIGH-01: hasUserVotedOnGate prüft on_behalf_of_user_id');
        $this->assert(str_contains($voteSql, 'g.reopened_at IS NULL OR v.created_at >= g.reopened_at'), 'HIGH-01: hasUserVotedOnGate filtert nach reopened_at');
        $this->assert(isset($voteParams[':uid_voter'], $voteParams[':uid_behalf']), 'HIGH-01: hasUserVotedOnGate nutzt eindeutige benannte Parameter');

        $pdo->executed = [];
        $realGateRepo->countApprovalsForGate(500);
        $countSql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($countSql, 'g.reopened_at IS NULL OR v.created_at >= g.reopened_at'), 'HIGH-01: countApprovalsForGate filtert nach reopened_at');
    }

    // =========================================================================
    // HIGH-07: Anti-Credential-Rebinding für OIDC & LDAP
    // =========================================================================

    private function testHigh07AntiCredentialRebindingLdapAndOidc(): void
    {
        $pdo = new Phase2RecordingPdo();
        $existingLdap = new LdapConfig(
            id: 1, isEnabled: true, serverName: 'AD', host: 'ad.corp.internal', port: 636,
            encryption: LdapEncryption::LDAPS, verifyCert: true, caCertPath: '/etc/ssl/corp.pem',
            bindDn: 'cn=svc,dc=corp', bindPasswordEncrypted: (string) Crypto::encrypt('SuperBindPass!'),
            baseDn: 'dc=corp', userSearchFilter: '(sAMAccountName=%s)', userSyncFilter: '(objectClass=user)',
            groupBaseDn: null, groupSearchFilter: '(objectClass=group)',
            groupMemberAttribute: 'memberOf', attributeMapping: ['username' => 'sAMAccountName', 'email' => 'mail'],
            defaultRoleId: 3, jitProvisioning: true,
            syncOnLogin: true, deactivateMissingUsers: false,
            lastSyncAt: null, lastSyncStatus: null, lastSyncMessage: null,
            createdAt: $this->now, updatedAt: $this->now,
        );

        $cfgRepo = new class($pdo, $existingLdap) extends LdapConfigRepository {
            public function __construct(PDO $pdo, private LdapConfig $cfg) { parent::__construct($pdo); }
            public function findConfig(): ?LdapConfig { return $this->cfg; }
            public function save(SaveLdapConfigDto $dto, ?int $existingId = null): LdapConfig { return $this->cfg; }
        };
        $mapRepo = new class($pdo) extends LdapGroupMappingRepository {};
        $userRepo = new class($pdo) extends UserRepository {};
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $now = null): int { return 1; }
        }, $this->clock);
        $ldapClient = new class implements LdapClientInterface {
            public function testConnection(\App\DTOs\TestLdapConnectionDto $dto): array { return ['success' => true, 'message' => 'ok']; }
            public function testBind(\App\DTOs\TestLdapBindDto $dto): array { return ['success' => true, 'message' => 'ok']; }
            public function authenticate(LdapConfig $config, string $username, string $password): bool { return false; }
            public function findUserByUsername(LdapConfig $config, string $username): ?\App\Models\LdapUserRecord { return null; }
            public function searchUsers(LdapConfig $config, ?string $customFilter = null, array $attributes = []): array { return []; }
            public function searchGroups(LdapConfig $config, ?string $filter = null): array { return []; }
            public function addMemberToGroup(LdapConfig $config, string $groupDn, string $userDn): bool { return true; }
            public function removeMemberFromGroup(LdapConfig $config, string $groupDn, string $userDn): bool { return true; }
        };
        $roleRepo = new class($pdo) extends RoleRepository {
            public function findById(int $id): ?Role {
                return new Role($id, 'requester', 'Antragsteller', null, true, UserRole::REQUESTER, new DateTimeImmutable('2026-01-01'));
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };

        $ldapSync = new LdapSyncService($pdo, $cfgRepo, $mapRepo, $userRepo, $auditLogger, $ldapClient, $this->clock, $roleRepo);

        // Host-Änderung ohne Passwort -> muss blockiert werden
        $blockedHostChange = false;
        try {
            $ldapSync->saveConfig(new SaveLdapConfigDto(
                isEnabled: true, serverName: 'AD', host: 'attacker.example.com', port: 636,
                encryption: LdapEncryption::LDAPS, verifyCert: true, caCertPath: '/etc/ssl/corp.pem',
                bindDn: 'cn=svc,dc=corp', bindPassword: null, baseDn: 'dc=corp',
                userSearchFilter: '(sAMAccountName=%s)', userSyncFilter: '(objectClass=user)',
                groupBaseDn: null, groupSearchFilter: '(objectClass=group)',
                groupMemberAttribute: 'memberOf', attributeMapping: ['username' => 'sAMAccountName', 'email' => 'mail'],
                defaultRoleId: 3, jitProvisioning: true,
                syncOnLogin: true, deactivateMissingUsers: false,
            ), 1, 1);
        } catch (ValidationException) {
            $blockedHostChange = true;
        }
        $this->assert($blockedHostChange, 'HIGH-07: LDAP saveConfig blockiert Host-Wechsel ohne erneutes Bind-Passwort');

        // verifyCert Downgrade (true -> false) ohne Passwort -> muss blockiert werden
        $blockedVerifyDowngrade = false;
        try {
            $ldapSync->saveConfig(new SaveLdapConfigDto(
                isEnabled: true, serverName: 'AD', host: 'ad.corp.internal', port: 636,
                encryption: LdapEncryption::LDAPS, verifyCert: false, caCertPath: '/etc/ssl/corp.pem',
                bindDn: 'cn=svc,dc=corp', bindPassword: null, baseDn: 'dc=corp',
                userSearchFilter: '(sAMAccountName=%s)', userSyncFilter: '(objectClass=user)',
                groupBaseDn: null, groupSearchFilter: '(objectClass=group)',
                groupMemberAttribute: 'memberOf', attributeMapping: ['username' => 'sAMAccountName', 'email' => 'mail'],
                defaultRoleId: 3, jitProvisioning: true,
                syncOnLogin: true, deactivateMissingUsers: false,
            ), 1, 1);
        } catch (ValidationException) {
            $blockedVerifyDowngrade = true;
        }
        $this->assert($blockedVerifyDowngrade, 'HIGH-07: LDAP saveConfig blockiert verifyCert-Deaktivierung ohne Bind-Passwort');

        // OIDC Anti-Credential-Rebinding Helper prüfen
        $oidcCtrlRef = new ReflectionMethod(\App\Controllers\Admin\OidcSecurityController::class, 'isOidcSecretReuseSafe');
        $oidcCtrlRef->setAccessible(true);
        $oidcDummy = (new \ReflectionClass(\App\Controllers\Admin\OidcSecurityController::class))->newInstanceWithoutConstructor();

        $this->assert(
            $oidcCtrlRef->invoke($oidcDummy, 'https://idp.corp.de/.well-known/openid-configuration', 'client-a', 'https://idp.corp.de/.well-known/openid-configuration', 'client-a') === true,
            'HIGH-07: Identische OIDC-Discovery-URL & Client-ID erlauben Secret-Wiederverwendung'
        );
        $this->assert(
            $oidcCtrlRef->invoke($oidcDummy, 'https://idp.corp.de/.well-known/openid-configuration', 'client-a', 'https://evil.example.org/.well-known/openid-configuration', 'client-a') === false,
            'HIGH-07: OIDC-Host-Wechsel verbietet Secret-Wiederverwendung'
        );
        $this->assert(
            $oidcCtrlRef->invoke($oidcDummy, 'https://idp.corp.de/.well-known/openid-configuration', 'client-a', 'http://idp.corp.de/.well-known/openid-configuration', 'client-a') === false,
            'HIGH-07: OIDC HTTPS->HTTP Downgrade verbietet Secret-Wiederverwendung'
        );
        $this->assert(
            $oidcCtrlRef->invoke($oidcDummy, 'https://idp.corp.de/.well-known/openid-configuration', 'client-a', 'https://idp.corp.de/.well-known/openid-configuration', 'client-b') === false,
            'HIGH-07: OIDC Client-ID-Wechsel verbietet Secret-Wiederverwendung'
        );

        // LdapApiController::parseBoolInput('false') muss false liefern (kein (bool)'false' === true Bug)
        $parseBoolRef = new ReflectionMethod(\App\Controllers\Api\LdapApiController::class, 'parseBoolInput');
        $parseBoolRef->setAccessible(true);
        $ldapApiDummy = (new \ReflectionClass(\App\Controllers\Api\LdapApiController::class))->newInstanceWithoutConstructor();
        $this->assert($parseBoolRef->invoke($ldapApiDummy, 'false', true) === false, 'HIGH-07: parseBoolInput("false") liefert false');
        $this->assert($parseBoolRef->invoke($ldapApiDummy, '0', true) === false, 'HIGH-07: parseBoolInput("0") liefert false');
        $this->assert($parseBoolRef->invoke($ldapApiDummy, 'true', false) === true, 'HIGH-07: parseBoolInput("true") liefert true');
    }

    // =========================================================================
    // HIGH-08: SCIM 2.0 & LDAP Custom-4AP Role Protection
    // =========================================================================

    private function testHigh08ScimAndLdapCustomDualControlRoleProtection(): void
    {
        $pdo = new Phase2RecordingPdo();
        $pdo->nextColumnValues = ['custom.sensitive.4ap'];

        $custom4apRole = new Role(
            id: 42, slug: 'security_operator', name: 'Security Operator', description: null,
            isSystem: false, baseRole: UserRole::AGENT, createdAt: $this->now,
            permissionSlugs: ['ticket.work', 'custom.sensitive.4ap'],
        );

        $roleRepo = new class($pdo, $custom4apRole) extends RoleRepository {
            public function __construct(PDO $pdo, private Role $r) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return $id === $this->r->id ? $this->r : null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->r->permissionSlugs; }
        };
        $scimMapRepo = new class($pdo) extends ScimMappingRepository {
            public function findByGroupName(string $groupName): ?\App\Models\ScimGroupMapping { return null; }
        };
        $scimService = new ScimProvisioningService(
            pdo:                   $pdo,
            scimTokenRepository:   new class($pdo) extends ScimTokenRepository {},
            scimMappingRepository: $scimMapRepo,
            userRepository:        new class($pdo) extends UserRepository {},
            roleRepository:        $roleRepo,
            auditLogger:           new AuditLoggerService(new class($pdo) extends AuditLogRepository {}, $this->clock),
            moduleService:         new class($pdo) extends ModuleManagementService {},
            clock:                 $this->clock,
        );

        $scimBlocked = false;
        try {
            $scimService->createGroupMapping(new CreateScimGroupMappingDto('AD-SecOps', 42, null), 1);
        } catch (ValidationException) {
            $scimBlocked = true;
        }
        $this->assert($scimBlocked, 'HIGH-08: SCIM createGroupMapping blockiert Custom-Rolle mit DB-markierter 4AP-Berechtigung');

        // LDAP saveMapping blockiert dieselbe Custom-4AP-Rolle
        $ldapSync = new LdapSyncService(
            pdo:                    $pdo,
            configRepository:       new class($pdo) extends LdapConfigRepository {},
            groupMappingRepository: new class($pdo) extends LdapGroupMappingRepository {},
            userRepository:         new class($pdo) extends UserRepository {},
            auditLogger:            new AuditLoggerService(new class($pdo) extends AuditLogRepository {}, $this->clock),
            ldapClient:             new class implements LdapClientInterface {
                public function testConnection(\App\DTOs\TestLdapConnectionDto $dto): array { return ['success' => true, 'message' => 'ok']; }
                public function testBind(\App\DTOs\TestLdapBindDto $dto): array { return ['success' => true, 'message' => 'ok']; }
                public function authenticate(LdapConfig $config, string $username, string $password): bool { return false; }
                public function findUserByUsername(LdapConfig $config, string $username): ?\App\Models\LdapUserRecord { return null; }
                public function searchUsers(LdapConfig $config, ?string $customFilter = null, array $attributes = []): array { return []; }
                public function searchGroups(LdapConfig $config, ?string $filter = null): array { return []; }
                public function addMemberToGroup(LdapConfig $config, string $groupDn, string $userDn): bool { return true; }
                public function removeMemberFromGroup(LdapConfig $config, string $groupDn, string $userDn): bool { return true; }
            },
            clock:                  $this->clock,
            roleRepository:         $roleRepo,
        );

        $ldapBlocked = false;
        try {
            $ldapSync->saveMapping(new \App\DTOs\SaveLdapGroupMappingDto(1, 'cn=secops,dc=corp', 'SecOps', 42, null, 10), null, 1);
        } catch (ValidationException) {
            $ldapBlocked = true;
        }
        $this->assert($ldapBlocked, 'HIGH-08: LDAP saveMapping blockiert Custom-Rolle mit DB-markierter 4AP-Berechtigung');
    }

    // =========================================================================
    // MED-03 & MED-07: MFA-Reset, TOTP Setup Replay & Atomare 4AP-Übergänge
    // =========================================================================

    private function testMed03AndMed07TotpResetReplayAndAtomicTransitions(): void
    {
        $pdo = new Phase2RecordingPdo();
        $sysAdmin = $this->makeUser(1, 1, UserRole::ADMIN, 'admin', 'sysadmin');
        $helpdesk = $this->makeUser(2, 2, UserRole::AGENT, 'helpdesk_mgr', 'helpdesk');
        $targetAdmin = $this->makeUser(3, 1, UserRole::ADMIN, 'admin', 'admin2');
        $targetRequester = $this->makeUser(4, 3, UserRole::REQUESTER, 'requester', 'normaluser');

        $users = [1 => $sysAdmin, 2 => $helpdesk, 3 => $targetAdmin, 4 => $targetRequester];
        $recordedAudits = [];
        $userRepo = new class($pdo, $users) extends UserRepository {
            public function __construct(PDO $pdo, private array $users) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
            public function resetTotp(int $userId): void {}
            public function updateTotp(int $userId, ?string $secretEncrypted, bool $enabled, ?string $recoveryJson): void {}
        };
        $auditLogger = new AuditLoggerService(new class($pdo, $recordedAudits) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$recorded) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $now = null): int {
                $this->recorded[] = $dto;
                return count($this->recorded);
            }
        }, $this->clock);

        $totp = new TotpService($pdo, $userRepo, $auditLogger, $this->clock);

        // 1. Nicht-Systemadmin darf MFA eines Systemadmins NICHT zurücksetzen
        $blockedNonAdminReset = false;
        try {
            $totp->resetTotpByAdmin(3, 2, '10.0.0.1', 'TestUA');
        } catch (AuthorizationException) {
            $blockedNonAdminReset = true;
        }
        $this->assert($blockedNonAdminReset, 'MED-03: Nicht-Systemadmin darf MFA eines Admins nicht zurücksetzen');

        // 2. Nicht-Systemadmin darf MFA eines normalen Requesters zurücksetzen (sofern user.manage vorhanden)
        $totp->resetTotpByAdmin(4, 2, '10.0.0.1', 'TestUA');
        $this->assert(true, 'MED-03: Nicht-Systemadmin darf MFA eines nicht-privilegierten Benutzers zurücksetzen');

        // 3. Systemadmin darf MFA eines anderen Admins zurücksetzen
        $totp->resetTotpByAdmin(3, 1, '10.0.0.1', 'TestUA');
        $this->assert(true, 'MED-03: Aktiver Systemadmin darf MFA eines Admins zurücksetzen');

        // 4. enableTotp speichert time_step als mfa_totp_verified (Anti-Replay)
        $recordedAudits = [];
        $secret = $totp->generateSecret();
        $code = $totp->generateOtp($secret, $this->now->getTimestamp());
        $totp->enableTotp(4, $secret, $code, 4, '10.0.0.5', 'TestUA');
        $foundStepAudit = false;
        foreach ($recordedAudits as $log) {
            if ($log->action === 'mfa_totp_verified' && isset($log->newValues['time_step'])) {
                $foundStepAudit = true;
                break;
            }
        }
        $this->assert($foundStepAudit, 'MED-07: enableTotp schreibt mfa_totp_verified mit time_step gegen Replay');

        // 5. ModuleRepository::updateRequestDecision() prüft WHERE status = 'pending' und rowCount() === 0 -> DomainException
        $pdo->executed = [];
        $pdo->nextAffectedRows = 0;
        $modRepo = new ModuleRepository($pdo);
        $modRaceCaught = false;
        try {
            $modRepo->updateRequestDecision(99, ModuleRequestStatus::APPROVED, 2, 'ok', $this->now);
        } catch (DomainException) {
            $modRaceCaught = true;
        }
        $this->assert($modRaceCaught, 'MED-07: ModuleRepository::updateRequestDecision wirft bei rowCount=0');
        $this->assert(str_contains($pdo->executed[0]['sql'] ?? '', "status` = 'pending'"), 'MED-07: ModuleRepository::updateRequestDecision filtert auf status=pending');

        // 6. ChangeWorkflowRepository::decideApproval() prüft WHERE status = 'pending' und rowCount() === 0 -> ConflictException
        $pdo->executed = [];
        $pdo->nextAffectedRows = 0;
        $cwRepo = new ChangeWorkflowRepository($pdo);
        $cwRaceCaught = false;
        try {
            $cwRepo->decideApproval(88, ApprovalStatus::APPROVED, 'ok', 2, $this->now);
        } catch (\App\Exceptions\ConflictException) {
            $cwRaceCaught = true;
        }
        $this->assert($cwRaceCaught, 'MED-07: ChangeWorkflowRepository::decideApproval wirft bei rowCount=0');
        $this->assert(str_contains($pdo->executed[0]['sql'] ?? '', "status` = 'pending'"), 'MED-07: ChangeWorkflowRepository::decideApproval filtert auf status=pending');
    }

    // =========================================================================
    // HIGH-02: Change Management Confidential SC Filtering
    // =========================================================================

    private function testHigh02ChangeConfidentialScFiltering(): void
    {
        $pdo = new Phase2RecordingPdo();
        $changeRepo = new ChangeManagementRepository($pdo);
        $workflowRepo = new ChangeWorkflowRepository($pdo);

        $pdo->executed = [];
        $changeRepo->listChanges(allowedServiceCenterIds: [1, 2], viewerUserId: 15);
        $listSql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($listSql, 'c.`service_center_id` IN ('), 'HIGH-02: Change listChanges filtert nach allowedServiceCenterIds');

        $pdo->executed = [];
        $changeRepo->findCalendarEntries($this->now, $this->now->modify('+7 days'), allowedServiceCenterIds: [1], viewerUserId: 15);
        $calSql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($calSql, 'c.`service_center_id` IN ('), 'HIGH-02: Change findCalendarEntries filtert nach allowedServiceCenterIds');

        $pdo->executed = [];
        $changeRepo->findConflicts($this->now, $this->now->modify('+2 hours'), [10], null, null, [1], 15);
        $confSql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($confSql, 'c.`service_center_id` IN ('), 'HIGH-02: Change findConflicts filtert nach allowedServiceCenterIds');

        $pdo->executed = [];
        $changeRepo->getKpis($this->now, null, [1], 15);
        $kpiSql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($kpiSql, 'c.`service_center_id` IN ('), 'HIGH-02: Change getKpis filtert nach allowedServiceCenterIds');

        $pdo->executed = [];
        $workflowRepo->findPendingApprovalsForUser(15, 'teamlead', true, [1]);
        $apprSql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($apprSql, 'c.`service_center_id` IN ('), 'HIGH-02: findPendingApprovalsForUser filtert nach allowedServiceCenterIds');
    }

    // =========================================================================
    // HIGH-04: App Procurement & Reporting Confidential SC Isolation
    // =========================================================================

    private function testHigh04ProcurementConfidentialScIsolation(): void
    {
        $pdo = new Phase2RecordingPdo();
        $confSc = new ServiceCenter(
            id: 9, slug: 'hr-conf', codePrefix: 'HR', name: 'Vorstand / HR',
            description: null, contactEmail: null, defaultSlaProfileId: null,
            isConfidential: true, isActive: true, createdAt: $this->now, updatedAt: $this->now,
        );
        $scRepo = new class($pdo, $confSc) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private ServiceCenter $sc) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter { return $id === $this->sc->id ? $this->sc : null; }
            public function findCentersForUser(int $userId): array { return $userId === 20 ? [$this->sc] : []; }
        };
        $userRepo = new class($pdo) extends UserRepository {
            public function findById(int $id): ?User { return null; }
        };
        $roleRepo = new class($pdo) extends RoleRepository {
            public function findById(int $id): ?Role { return null; }
        };
        $irmRepo = new class($pdo) extends IrmRepository {
            public function findUserPositions(int $userId, bool $onlyActive = true): array { return []; }
        };
        $depRepo = new class($pdo) extends UserDeputyRepository {
            public function findPrincipalsForDeputy(int $deputyUserId, bool $onlyActive = true): array { return []; }
        };

        $accessService = new AppProcurementAccessService($pdo, $userRepo, $roleRepo, $scRepo, $irmRepo, $depRepo, $this->clock);

        $proc = new AppProcurementRequest(
            id: 77, requestNumber: 'APP#2026-12-12-0077', blueprintId: 1,
            title: 'Vertrauliche HR-Software', applicationName: 'HRSecret', vendorName: 'Vendor',
            targetVersion: '1.0', deploymentModel: ApplicationDeploymentModel::SAAS,
            status: ProcurementStatus::IN_REVIEW, currentStageKey: 's1',
            requesterUserId: 5, businessOwnerUserId: null, technicalOwnerUserId: null,
            serviceCenterId: 9, costCenter: null, estimatedUsersCount: 5,
            estimatedOneTimeCost: 0.0, estimatedAnnualCost: 1000.0, currency: 'EUR',
            intakeData: [], blueprintSnapshot: [], finalDecisionSummary: null,
            compiledConditionsText: null, linkedCmdbCiId: null, linkedContractId: null,
            linkedLicenseId: null, linkedChangeTicketId: null, finalPdfStoragePath: null,
            finalPdfSha256: null, submittedAt: $this->now, completedAt: null,
            createdAt: $this->now, updatedAt: $this->now,
        );

        // Benutzer mit procurement.view.all + procurement.manage OHNE service_center.view_all und OHNE SC-Mitgliedschaft
        $outsiderCtx = $accessService->buildContext(12, 'agent', ['procurement.view.all', 'procurement.manage']);
        $this->assert(
            $accessService->canViewProcurement($proc, [], $outsiderCtx) === false,
            'HIGH-04: procurement.view.all/manage darf vertrauliche SC-Akte ohne SC-Mitgliedschaft oder service_center.view_all nicht sehen'
        );

        // Mitglied des vertraulichen Centers (userId 20) darf sehen
        $memberCtx = $accessService->buildContext(20, 'agent', ['procurement.view.all']);
        $this->assert(
            $accessService->canViewProcurement($proc, [], $memberCtx) === true,
            'HIGH-04: Mitglied des vertraulichen Centers darf Beschaffungsakte sehen'
        );

        // Benutzer mit service_center.view_all darf sehen
        $globalViewCtx = $accessService->buildContext(12, 'agent', ['procurement.view.all', 'service_center.view_all']);
        $this->assert(
            $accessService->canViewProcurement($proc, [], $globalViewCtx) === true,
            'HIGH-04: Benutzer mit service_center.view_all darf vertrauliche Beschaffungsakte sehen'
        );

        // ReportingService wendet allowedServiceCenterIds auf SQL an
        $pdo->executed = [];
        $repSvc = new AppProcurementReportingService(
            $pdo,
            new AppProcurementRepository($pdo),
            new AppProcurementGateRepository($pdo),
            new AppProcurementBlueprintRepository($pdo),
            $scRepo,
        );
        $repSvc->getSummary(new ProcurementReportingFilterDto(allowedServiceCenterIds: [1, 2]));
        $repSql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($repSql, 'r.service_center_id IN (:sum_sc_0, :sum_sc_1)'), 'HIGH-04: ProcurementReportingService filtert vertrauliche Service-Center im SQL');
    }

    // =========================================================================
    // HIGH-05: Ticket AI Summary blockiert Requester (Interne Notizen)
    // =========================================================================

    private function testHigh05AiSummaryBlocksRequester(): void
    {
        $pdo = new Phase2RecordingPdo();
        $requester = $this->makeUser(50, 3, UserRole::REQUESTER, 'requester', 'req50');
        $ticket = new Ticket(
            id: 200, ticketNumber: 'INC-2026-0200', type: TicketType::INCIDENT,
            catalogItemId: null, catalogItemName: null, requesterId: 50,
            requesterName: 'Req50 Test', requesterDepartment: 'HR',
            assignedAgentId: 2, assignedAgentName: 'Agent', masterTicketId: null,
            title: 'Vertrauliche Meldung', description: 'Details', category: 'HR',
            status: TicketStatus::IN_PROGRESS, impact: Impact::MEDIUM, urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM, customFields: null, resolutionSummary: null,
            version: 1, resolvedAt: null, closedAt: null, createdAt: $this->now, updatedAt: $this->now,
            serviceCenterId: 9,
        );

        $ticketRepo = new class($pdo, $ticket) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $t) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $id === $this->t->id ? $this->t : null; }
        };
        $userRepo = new class($pdo, $requester) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === $this->u->id ? $this->u : null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };
        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter($id, 'conf-sc', 'CF', 'ConfSC', null, null, null, true, true);
            }
            public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool { return false; }
        };
        $llmCfg = LlmConfiguration::fromDatabaseRow([
            'id' => 1, 'is_enabled' => 1, 'provider' => 'ollama', 'api_url' => 'http://localhost:11434', 'model_name' => 'llama3.2',
        ]);
        $aiCfg = new AiConfigurationService(
            pdo:              $pdo,
            taskRepository:   new class($pdo) extends \App\Repositories\AiTaskConfigurationRepository {
                public function ensureDefaultTasksExist(): void {}
            },
            globalRepository: new class($pdo, $llmCfg) extends \App\Repositories\LlmConfigurationRepository {
                public function __construct(PDO $pdo, private LlmConfiguration $cfg) { parent::__construct($pdo); }
                public function findConfig(): ?LlmConfiguration { return $this->cfg; }
            },
            llmClient:        new OllamaClient(),
            auditLogger:      new AuditLoggerService(new class($pdo) extends AuditLogRepository {}, $this->clock),
            clock:            $this->clock,
            moduleService:    new class($pdo) extends ModuleManagementService {
                public function isEnabled(\App\Enums\SystemModule|string $module): bool { return true; }
            },
        );

        $aiSvc = new TicketAiAssistantService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            serviceCenterRepository: $scRepo,
            aiConfigService:         $aiCfg,
            llmClient:               new OllamaClient(),
            auditLogger:             new AuditLoggerService(new class($pdo) extends AuditLogRepository {}, $this->clock),
            clock:                   $this->clock,
            userRepository:          $userRepo,
        );

        $blockedRequester = false;
        try {
            $aiSvc->summarizeTicket(200, 50);
        } catch (AuthorizationException) {
            $blockedRequester = true;
        }
        $this->assert($blockedRequester, 'HIGH-05: summarizeTicket blockiert Requester trotz eigener requesterId (Schutz interner Notizen)');
    }

    // =========================================================================
    // HIGH-09: CMDB Recent Tickets & Status Broadcast Linking Confidential SC
    // =========================================================================

    private function testHigh09CmdbTicketsAndStatusBroadcastConfidentialSc(): void
    {
        $pdo = new Phase2RecordingPdo();
        $cmdbRepo = new CmdbRepository($pdo);

        $pdo->executed = [];
        $cmdbRepo->findRecentTicketsForCi(10, 5, 0, [1, 2], null, 15);
        $sql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($sql, 't.service_center_id IN (:ci_t_sc_0, :ci_t_sc_1)'), 'HIGH-09: findRecentTicketsForCi filtert nach allowedServiceCenterIds');

        $pdo->executed = [];
        $cmdbRepo->findRecentTicketsForCi(10, 5, 0, null, 55, 55);
        $reqSql = $pdo->executed[0]['sql'] ?? '';
        $this->assert(str_contains($reqSql, 't.requester_id = :only_req_id'), 'HIGH-09: findRecentTicketsForCi filtert auf onlyRequesterId für Nicht-Staff');

        // StatusPageService::linkTicket blockiert Nicht-Mitglied bei vertraulichem Ticket
        $confTicket = new Ticket(
            id: 300, ticketNumber: 'INC-2026-0300', type: TicketType::INCIDENT,
            catalogItemId: null, catalogItemName: null, requesterId: 1,
            requesterName: 'Req', requesterDepartment: null, assignedAgentId: null,
            assignedAgentName: null, masterTicketId: null, title: 'Geheim', description: 'Geheim',
            category: 'HR', status: TicketStatus::NEW, impact: Impact::LOW, urgency: Urgency::LOW,
            priority: Priority::P4_LOW, customFields: null, resolutionSummary: null,
            version: 1, resolvedAt: null, closedAt: null, createdAt: $this->now, updatedAt: $this->now,
            serviceCenterId: 9,
        );
        $broadcast = new ServiceIncidentBroadcast(
            id: 7, serviceId: 1, title: 'Outage', message: 'Msg',
            severity: \App\Enums\BroadcastSeverity::WARNING, status: \App\Enums\BroadcastStatus::INVESTIGATING,
            startTime: $this->now, endTime: null, pauseSla: false, showBannerInPortal: true,
            createdByUserId: 1, createdAt: $this->now, updatedAt: $this->now,
        );
        $spRepo = new class($pdo, $broadcast) extends StatusPageRepository {
            public function __construct(PDO $pdo, private ServiceIncidentBroadcast $b) { parent::__construct($pdo); }
            public function findBroadcastById(int $id): ?ServiceIncidentBroadcast { return $this->b; }
        };
        $tRepo = new class($pdo, $confTicket) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $t) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $this->t; }
        };
        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter($id, 'conf', 'CF', 'Conf', null, null, null, true, true);
            }
            public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool { return false; }
        };
        $agent = $this->makeUser(15, 2, UserRole::AGENT, 'agent', 'agent15');
        $uRepo = new class($pdo, $agent) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->u; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.work']; }
        };

        $spService = new StatusPageService(
            repository:              $spRepo,
            auditLogger:             new AuditLoggerService(new class($pdo) extends AuditLogRepository {}, $this->clock),
            clock:                   $this->clock,
            pdo:                     $pdo,
            userRepository:          $uRepo,
            ticketRepository:        $tRepo,
            serviceCenterRepository: $scRepo,
        );

        $blockedLink = false;
        try {
            $spService->linkTicket(new LinkBroadcastTicketDto(7, 300, 15));
        } catch (AuthorizationException) {
            $blockedLink = true;
        }
        $this->assert($blockedLink, 'HIGH-09: StatusPageService::linkTicket blockiert Verknüpfung eines vertraulichen Tickets durch Nicht-Mitglied');
    }

    // =========================================================================
    // MED-05: Macro Pending Approvals Lock & Granular Permissions
    // =========================================================================

    private function testMed05MacroPendingApprovalAndGranularPermissions(): void
    {
        $pdo = new Phase2RecordingPdo();
        $agent = $this->makeUser(3, 2, UserRole::AGENT, 'agent', 'agent3');
        $ticket = new Ticket(
            id: 400, ticketNumber: 'INC-2026-0400', type: TicketType::INCIDENT,
            catalogItemId: null, catalogItemName: null, requesterId: 5,
            requesterName: 'Max', requesterDepartment: null, assignedAgentId: 3,
            assignedAgentName: 'Agent', masterTicketId: null, title: 'Test', description: 'Desc',
            category: 'IT', status: TicketStatus::IN_PROGRESS, impact: Impact::LOW, urgency: Urgency::LOW,
            priority: Priority::P4_LOW, customFields: null, resolutionSummary: 'Done',
            version: 1, resolvedAt: null, closedAt: null, createdAt: $this->now, updatedAt: $this->now,
            serviceCenterId: 1,
        );
        $prioMacro = new TicketMacro(
            id: 10, serviceCenterId: 1, name: 'Set Prio', description: null, isActive: true,
            createdByUserId: 1, createdAt: $this->now, updatedAt: $this->now,
            actions: [new TicketMacroAction(id: 1, macroId: 10, actionType: MacroActionType::SET_PRIORITY, actionValue: ['impact' => 'high', 'urgency' => 'high'], sortOrder: 1)],
        );
        $resolveMacro = new TicketMacro(
            id: 11, serviceCenterId: 1, name: 'Resolve', description: null, isActive: true,
            createdByUserId: 1, createdAt: $this->now, updatedAt: $this->now,
            actions: [new TicketMacroAction(id: 2, macroId: 11, actionType: MacroActionType::SET_STATUS, actionValue: ['status' => 'resolved', 'resolution_summary' => 'Erledigt'], sortOrder: 1)],
        );
        $macros = [10 => $prioMacro, 11 => $resolveMacro];

        $macroRepo = new class($pdo, $macros) extends TicketMacroRepository {
            public function __construct(PDO $pdo, private array $macros) { parent::__construct($pdo); }
            public function findById(int $id): ?TicketMacro { return $this->macros[$id] ?? null; }
        };
        $ticketRepo = new class($pdo, $ticket) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $t) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $this->t; }
        };
        $userRepo = new class($pdo, $agent) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->u; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.work']; }
        };
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository {}, $this->clock);
        $canned = new CannedResponseService($pdo, new class($pdo) extends \App\Repositories\CannedResponseRepository {}, $auditLogger, $this->clock);

        $macroSvc = new MacroExecutionService(
            pdo:                   $pdo,
            macroRepository:       $macroRepo,
            cannedResponseService: $canned,
            ticketRepository:      $ticketRepo,
            userRepository:        $userRepo,
            stateMachine:          new TicketStateMachine(),
            priorityMatrix:        new PriorityMatrixService(new SlaCalculatorService($this->clock), $this->clock),
            slaCalculator:         new SlaCalculatorService($this->clock),
            slaRepository:         new SlaRepository($pdo),
            auditLogger:           $auditLogger,
            eventDispatcher:       new EventDispatcher(),
            clock:                 $this->clock,
        );

        // 1. SET_PRIORITY ohne sla.override wird blockiert
        $blockedPrio = false;
        try {
            $macroSvc->executeMacro(new ExecuteMacroDto(400, 10, 3, UserRole::AGENT, actorPermissions: ['ticket.work']));
        } catch (AuthorizationException) {
            $blockedPrio = true;
        }
        $this->assert($blockedPrio, 'MED-05: Makro SET_PRIORITY ohne sla.override wird abgelehnt');

        // 2. SET_STATUS -> RESOLVED wird blockiert, wenn offene Genehmigung existiert (scalarResult = 1)
        $pdo->nextScalarResult = 1;
        $blockedResolve = false;
        try {
            $macroSvc->executeMacro(new ExecuteMacroDto(400, 11, 3, UserRole::AGENT, actorPermissions: ['ticket.work']));
        } catch (ValidationException) {
            $blockedResolve = true;
        }
        $this->assert($blockedResolve, 'MED-05: Makro SET_STATUS -> RESOLVED respektiert offene Ticket-Genehmigungen');
    }

    // =========================================================================
    // MED-06: Reporting Fail-Closed & Real Audit IP
    // =========================================================================

    private function testMed06ReportingFailClosedAndRealAuditIp(): void
    {
        $pdo = new Phase2RecordingPdo();
        $pdo->throwOnPrepare = true;

        $repRepo = new ReportingRepository($pdo);
        $visible = $repRepo->findVisibleServiceCenterIdsForUser(15);
        $this->assert($visible === [], 'MED-06: ReportingRepository::findVisibleServiceCenterIdsForUser liefert fail-closed [] statt null bei DB-Fehler');

        // Echte IP & User-Agent im Report-Export-Audit-Log
        $auditLogs = [];
        $okPdo = new Phase2RecordingPdo();
        $mockRepRepo = new class($okPdo) extends ReportingRepository {
            public function findTicketsForExport(?string $startDate = null, ?string $endDate = null, ?array $allowedCenterIds = null): array {
                return [['id' => 1, 'title' => 'T1']];
            }
        };
        $auditLogger = new AuditLoggerService(new class($okPdo, $auditLogs) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$logs) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $now = null): int {
                $this->logs[] = $dto;
                return 1;
            }
        }, $this->clock);

        $repSvc = new ReportingService($mockRepRepo, $auditLogger, $this->clock);
        $repSvc->generateExport(new ReportExportRequestDto(
            reportType: ReportType::KPI_SUMMARY,
            format:     ExportFormat::CSV,
            userId:     7,
            ipAddress:  '198.51.100.42',
            userAgent:  'Mozilla/5.0 AuditCheck',
        ));
        $this->assert(($auditLogs[0]->ipAddress ?? '') === '198.51.100.42', 'MED-06: ReportingService übernimmt echte Client-IP im Audit-Log');
        $this->assert(($auditLogs[0]->userAgent ?? '') === 'Mozilla/5.0 AuditCheck', 'MED-06: ReportingService übernimmt echten User-Agent im Audit-Log');
    }

    // =========================================================================
    // HIGH-10: Fail-Closed Decryption Fallbacks
    // =========================================================================

    private function testHigh10FailClosedDecryptionFallbacks(): void
    {
        $llm = LlmConfiguration::fromDatabaseRow([
            'id'         => 1,
            'is_enabled' => 1,
            'provider'   => 'openai_compatible',
            'api_url'    => 'https://api.example.com',
            'model_name' => 'gpt-4o-mini',
            'api_key'    => 'corrupt-unencrypted-ciphertext-xyz',
        ]);
        $this->assert($llm->apiKey === null, 'HIGH-10: LlmConfiguration liefert null statt Roh-Chiffretext bei Entschlüsselungsfehler');

        $sub = WebhookSubscription::fromDatabaseRow([
            'id'                => 1,
            'name'              => 'Hook',
            'target_url'        => 'https://example.com/hook',
            'secret_token'      => 'corrupt-webhook-token-xyz',
            'subscribed_events' => '["*"]',
        ]);
        $this->assert($sub->secretToken === null, 'HIGH-10: WebhookSubscription liefert null bei Entschlüsselungsfehler');

        $qi = WebhookQueueItem::fromDatabaseRow([
            'id'              => 1,
            'subscription_id' => 1,
            'event_name'      => 'ticket.created',
            'payload_json'    => '{}',
            'secret_token'    => 'corrupt-queue-token-xyz',
        ]);
        $this->assert($qi->secretToken === null, 'HIGH-10: WebhookQueueItem liefert null bei Entschlüsselungsfehler');

        $connector = new CmdbExternalConnector(
            id: 1, name: 'i-doit', provider: CmdbProviderType::IDOIT,
            apiUrl: 'https://idoit.example.com/jsonrpc.php',
            apiKeyEncrypted: 'corrupt-idoit-secret-xyz',
            tenantId: null, isActive: true, syncMode: CmdbSyncMode::BIDIRECTIONAL,
            syncIntervalMinutes: 30, attributeMapping: null, filterCriteria: null,
            lastSyncRunAt: null, lastSyncStatus: null, lastErrorMessage: null,
            createdAt: $this->now, updatedAt: $this->now,
        );
        $transportCalled = false;
        $adapter = new IdoitJsonRpcAdapter($connector, static function () use (&$transportCalled): array {
            $transportCalled = true;
            return [];
        });
        $idoitRes = $adapter->testConnection();
        $this->assert($transportCalled === false, 'HIGH-10: IdoitJsonRpcAdapter ruft Transport bei Entschlüsselungsfehler niemals auf');
        $this->assert($idoitRes->success === false && str_contains($idoitRes->message, 'entschlüsselt'), 'HIGH-10: IdoitJsonRpcAdapter meldet fail-closed Entschlüsselungsfehler');
    }

    // =========================================================================
    // HIGH-11 & MED-12: SSRF Host, MailAccount & Migration Validation
    // =========================================================================

    private function testHigh11AndMed12SsrfHostMailAndMigrationValidation(): void
    {
        foreach (['-evil.host', 'host?query=1', 'host#frag', 'mail.corp.de:993', '169.254.169.254'] as $badHost) {
            $blocked = false;
            try {
                UrlSafetyValidator::assertSafeHost($badHost, allowPrivate: true, resolveDns: false);
            } catch (ValidationException) {
                $blocked = true;
            }
            $this->assert($blocked, "HIGH-11: assertSafeHost blockiert '{$badHost}'");
        }

        // MailAccountService: ungültige Verschlüsselung & SSRF-Host ablehnen; OAuth-Token-Cache bei Änderung leeren
        $pdo = new Phase2RecordingPdo();
        $clearTokenCalled = false;
        $existingOAuth = new MailAccount(
            id: 5, name: 'Support', emailAddress: 'support@example.de', fromName: 'Support',
            providerType: MailProviderType::MS_GRAPH, targetServiceCenterId: 1, defaultCategory: 'IT',
            tenantId: 'tenant-1', clientId: 'client-1', clientSecretEncrypted: (string) Crypto::encrypt('old-sec'),
            graphMailboxUpn: 'support@example.de', graphFolder: 'Inbox',
            graphPostAction: \App\Enums\MailPostProcessAction::MARK_READ, graphArchiveFolder: null,
            cachedAccessTokenEncrypted: (string) Crypto::encrypt('old-token'),
            tokenExpiresAt: $this->now->modify('+1 hour'),
            imapHost: null, imapPort: null, imapEncryption: null, imapUsername: null, imapPasswordEncrypted: null,
            smtpHost: null, smtpPort: null, smtpEncryption: null, smtpUsername: null, smtpPasswordEncrypted: null,
            isIngestEnabled: true, isOutboundEnabled: true, isDefaultOutbound: false, importAttachments: true,
            lastPolledAt: null, lastPollStatus: null, lastPollMessage: null,
            createdAt: $this->now, updatedAt: $this->now,
        );
        $mailRepo = new class($pdo, $existingOAuth, $clearTokenCalled) extends MailAccountRepository {
            public function __construct(PDO $pdo, private MailAccount $acc, private bool &$cleared) { parent::__construct($pdo); }
            public function findById(int $id): ?MailAccount { return $this->acc; }
            public function findRawSecretsById(int $id): ?array { return ['client_secret_encrypted' => (string) Crypto::encrypt('old-sec'), 'imap_password_encrypted' => null, 'smtp_password_encrypted' => null]; }
            public function update(int $id, SaveMailAccountDto $dto, ?string $encryptedClientSecret, ?string $encryptedImapPass, ?string $encryptedSmtpPass): void {}
            public function clearCachedToken(int $id): void { $this->cleared = true; }
        };
        $mailSvc = new MailAccountService(
            mailAccountRepository:   $mailRepo,
            serviceCenterRepository: null,
            auditLogger:             new AuditLoggerService(new class($pdo) extends AuditLogRepository {
                public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $now = null): int { return 1; }
            }, $this->clock),
            msGraphClient:           new \App\Services\MsGraphClientService($this->clock),
            clock:                   $this->clock,
            pdo:                     $pdo,
        );

        $invalidEncBlocked = false;
        try {
            $mailSvc->saveAccount(new SaveMailAccountDto(
                name: 'IMAP', emailAddress: 'imap@example.de', fromName: 'IMAP',
                providerType: MailProviderType::IMAP_SMTP, targetServiceCenterId: 1, defaultCategory: 'IT',
                imapHost: 'mail.example.de', imapPort: 993, imapEncryption: 'plain_invalid', imapUsername: 'u', imapPassword: 'p',
                smtpHost: 'smtp.example.de', smtpPort: 587, smtpEncryption: 'starttls', smtpUsername: 'u', smtpPassword: 'p',
            ));
        } catch (ValidationException) {
            $invalidEncBlocked = true;
        }
        $this->assert($invalidEncBlocked, 'MED-12: MailAccountService lehnt ungültigen Verschlüsselungsmodus ab');

        // OAuth clientId-Wechsel leert cached_access_token
        $mailSvc->saveAccount(new SaveMailAccountDto(
            name: 'Support', emailAddress: 'support@example.de', fromName: 'Support',
            providerType: MailProviderType::MS_GRAPH, targetServiceCenterId: 1, defaultCategory: 'IT',
            tenantId: 'tenant-1', clientId: 'client-2-new', clientSecret: 'new-secret',
            graphMailboxUpn: 'support@example.de',
        ), 5, 1);
        $this->assert($clearTokenCalled, 'MED-12: MailAccountService leert OAuth-Token-Cache bei Client-Änderung');

        // DatabaseMigrationService blockiert Cloud-Metadaten-Host & sqlite-Treiber
        $migSvc = new DatabaseMigrationService();
        $migHostBlocked = false;
        try {
            $migSvc->migrateSchema(['driver' => 'mysql', 'host' => '169.254.169.254', 'database' => 'sa']);
        } catch (ValidationException) {
            $migHostBlocked = true;
        }
        $this->assert($migHostBlocked, 'MED-12: DatabaseMigrationService::migrateSchema blockiert Cloud-Metadaten-Host');

        $migSqliteBlocked = false;
        try {
            $migSvc->transferChunk(['driver' => 'sqlite', 'database' => '/tmp/evil.db'], 'roles');
        } catch (RuntimeException) {
            $migSqliteBlocked = true;
        }
        $this->assert($migSqliteBlocked, 'MED-12: DatabaseMigrationService::transferChunk blockiert sqlite-Treiber');
    }

    // =========================================================================
    // HIGH-12: SQL-Grants, DSN-Validierung & Fail-Closed DB
    // =========================================================================

    private function testHigh12SqlGrantsDsnAndFailClosedDb(): void
    {
        $grantSvc = new DatabaseGrantGeneratorService();

        // PostgreSQL Single-User mit $$ im Passwort nutzt sicheres Dollar-Tag statt bare $$
        $pgOut = $grantSvc->generateFromDto(new GenerateDatabaseGrantsDto(
            tier:        'a',
            driver:      'pgsql',
            database:    'serviceanker',
            appUser:     'sa_app',
            appPassword: 'Pass$$;DROP TABLE users;--',
            schema:      'public',
        ));
        $this->assert(str_contains($pgOut['sql'], 'DO $sa_grant$'), 'HIGH-12: PostgreSQL Single-User nutzt kollisionsfreies $sa_grant$-Tag');
        $this->assert(!str_contains($pgOut['sql'], "DO \$\$"), 'HIGH-12: PostgreSQL Single-User vermeidet nacktes DO $$');

        // SQL Server Single-User neutralisiert GO-Batch-Separator & Zeilenumbrüche
        $msOut = $grantSvc->generateFromDto(new GenerateDatabaseGrantsDto(
            tier:        'a',
            driver:      'sqlsrv',
            database:    "sa_db\nGO\nDROP DATABASE master",
            appUser:     'sa_user',
            appPassword: "Pw'\r\nGO\r\n--evil",
        ));
        $this->assert(!str_contains($msOut['sql'], "Pw'\r\n"), 'HIGH-12: SQL Server Single-User entfernt Zeilenumbrüche im Passwort');
        $this->assert(!str_contains($msOut['sql'], "GO\nDROP DATABASE"), 'HIGH-12: SQL Server Single-User entfernt GO-Batch-Injektion im DB-Namen');

        // Database::buildDsnAndOptions lehnt manipulierte ssl_mode / host / database Parameter ab
        foreach ([
            ['driver' => 'pgsql', 'host' => 'db.local', 'database' => 'sa', 'ssl_mode' => 'prefer host=evil'],
            ['driver' => 'sqlsrv', 'host' => 'np:evil\\pipe\\sql', 'database' => 'sa'],
            ['driver' => 'pgsql', 'host' => 'db.local dbname=evil', 'database' => 'sa'],
            ['driver' => 'mysql', 'host' => 'db.local', 'database' => 'sa=1'],
        ] as $idx => $badCfg) {
            $threw = false;
            try {
                Database::buildDsnAndOptions($badCfg);
            } catch (RuntimeException) {
                $threw = true;
            }
            $this->assert($threw, "HIGH-12: Database::buildDsnAndOptions blockiert unsichere Konfiguration #{$idx}");
        }

        // Fail-Closed DB bei APP_ENV=staging mit Default-Passwort
        $oldEnv = getenv('APP_ENV');
        try {
            putenv('APP_ENV=staging');
            $_ENV['APP_ENV'] = 'staging';
            $stagingBlocked = false;
            try {
                Database::createConnection(['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'sa', 'username' => 'sa', 'password' => 'secret_password']);
            } catch (RuntimeException) {
                $stagingBlocked = true;
            }
            $this->assert($stagingBlocked, 'HIGH-12: Database::createConnection fail-closed bei APP_ENV=staging mit Default-Passwort');
        } finally {
            if ($oldEnv !== false) {
                putenv("APP_ENV={$oldEnv}");
                $_ENV['APP_ENV'] = $oldEnv;
            } else {
                putenv('APP_ENV=testing');
                $_ENV['APP_ENV'] = 'testing';
            }
        }
    }

    // =========================================================================
    // MED-13: OIDC JWK alg/crv Binding, UserInfo sub-Match, HTTPS & Cookie
    // =========================================================================

    private function testMed13OidcJwkUserInfoHttpsAndEncryptedCookie(): void
    {
        $pdo = new Phase2RecordingPdo();
        $oidcSvc = new OidcAuthService(
            $pdo,
            new UserRepository($pdo),
            new OidcConfigRepository($pdo),
            new RoleRepository($pdo),
            new AuditLoggerService(new class($pdo) extends AuditLogRepository {}, $this->clock),
            $this->clock,
        );

        // 1. JWK alg & EC crv Mismatch wird abgelehnt
        $resolveRef = new ReflectionMethod(OidcAuthService::class, 'resolvePublicKeyPemFromJwks');
        $resolveRef->setAccessible(true);

        $algMismatch = false;
        try {
            $resolveRef->invoke($oidcSvc, [
                ['kty' => 'EC', 'use' => 'sig', 'kid' => 'k1', 'alg' => 'ES384', 'crv' => 'P-384', 'x' => 'AA', 'y' => 'BB'],
            ], 'k1', 'ES256');
        } catch (ValidationException) {
            $algMismatch = true;
        }
        $this->assert($algMismatch, 'MED-13: JWK mit abweichendem alg/crv (ES384/P-384 vs ES256) wird abgelehnt');

        $crvMismatch = false;
        try {
            $resolveRef->invoke($oidcSvc, [
                ['kty' => 'EC', 'use' => 'sig', 'kid' => 'k2', 'crv' => 'P-384', 'x' => 'AA', 'y' => 'BB'],
            ], 'k2', 'ES256');
        } catch (ValidationException) {
            $crvMismatch = true;
        }
        $this->assert($crvMismatch, 'MED-13: EC-JWK ohne alg aber mit falscher Kurve (P-384 für ES256) wird abgelehnt');

        // 2. HTTPS-Pflicht in Produktion für OIDC Discovery
        $oldEnv = getenv('APP_ENV');
        try {
            putenv('APP_ENV=production');
            $_ENV['APP_ENV'] = 'production';
            $oidcSvc->setHttpTransport(static fn(): array => ['status' => 200, 'body' => '{}', 'headers' => []]);
            $httpBlocked = false;
            try {
                $oidcSvc->fetchDiscovery('http://idp.example.com/.well-known/openid-configuration');
            } catch (ValidationException) {
                $httpBlocked = true;
            }
            $this->assert($httpBlocked, 'MED-13: OIDC fetchDiscovery lehnt http:// in Produktion ab');
        } finally {
            if ($oldEnv !== false) {
                putenv("APP_ENV={$oldEnv}");
                $_ENV['APP_ENV'] = $oldEnv;
            } else {
                putenv('APP_ENV=testing');
                $_ENV['APP_ENV'] = 'testing';
            }
        }

        // 3. Verschlüsseltes OIDC-Transaktions-Cookie (kein Klartext, Manipulation erkannt)
        $authDummy = (new \ReflectionClass(\App\Controllers\AuthController::class))->newInstanceWithoutConstructor();
        $readCookieRef = new ReflectionMethod(\App\Controllers\AuthController::class, 'readAndVerifyOidcTransactionCookie');
        $readCookieRef->setAccessible(true);

        $plainJson = json_encode([
            'state'    => 'st-123',
            'verifier' => 'secret-pkce-verifier-xyz',
            'nonce'    => 'nn-456',
            'exp'      => time() + 300,
        ], JSON_THROW_ON_ERROR);
        $cipherCookie = Crypto::encrypt($plainJson, Crypto::derivePurposeKey('oidc_tx'));
        $this->assert($cipherCookie !== null && !str_contains($cipherCookie, 'secret-pkce-verifier-xyz'), 'MED-13: OIDC-Cookie ist AES-256-GCM-verschlüsselt');

        $_COOKIE['SERVICEANKER_OIDC_TX'] = $cipherCookie;
        $parsed = $readCookieRef->invoke($authDummy);
        $this->assert(is_array($parsed) && ($parsed['verifier'] ?? '') === 'secret-pkce-verifier-xyz', 'MED-13: Verschlüsseltes OIDC-Cookie wird korrekt entschlüsselt');

        $_COOKIE['SERVICEANKER_OIDC_TX'] = $cipherCookie . 'tamper';
        $this->assert($readCookieRef->invoke($authDummy) === null, 'MED-13: Manipuliertes OIDC-Cookie wird abgewiesen');
        unset($_COOKIE['SERVICEANKER_OIDC_TX']);
    }
}
