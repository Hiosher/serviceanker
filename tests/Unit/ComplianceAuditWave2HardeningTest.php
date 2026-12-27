<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\DemoMode;
use App\DTOs\CreateKbArticleDto;
use App\DTOs\Macro\CreateCannedResponseDto;
use App\DTOs\Macro\CreateTicketMacroDto;
use App\DTOs\Macro\UpdateCannedResponseDto;
use App\DTOs\Macro\UpdateTicketMacroDto;
use App\DTOs\Module\ReviewModuleStateChangeDto;
use App\DTOs\Procurement\AnalyzeProcurementDocumentsRequestDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\Vulnerability\TriageAdvisoryDto;
use App\Enums\AiTask;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ApprovalStatus;
use App\Enums\LlmProvider;
use App\Enums\ModuleRequestStatus;
use App\Enums\ProcurementGateStatus;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Enums\VulnerabilityAdvisoryTriageStatus;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AiTaskConfiguration;
use App\Models\LicenseAssignment;
use App\Models\LlmConfiguration;
use App\Models\ModuleActivationRequest;
use App\Models\Role;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\SoftwareLicenseRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\AiConfigurationService;
use App\Services\AppProcurementAiAssistantService;
use App\Services\AssetLabelService;
use App\Services\AuditLoggerService;
use App\Services\DatabaseMigrationService;
use App\Services\LicenseComplianceService;
use App\Services\Llm\OllamaClient;
use App\Services\ModuleManagementService;
use App\Services\RoleService;
use App\Services\TotpService;
use App\Services\Vulnerability\VulnerabilityHttpClient;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\Wave2MockPdo')) {
    class Wave2MockPdo extends PDO
    {
        public bool $txActive = false;
        /** @var array<int, array{last_totp_time_step: ?int, totp_recovery_codes_hash: ?string}> */
        public array $users = [];
        /** @var array<int, string> */
        public array $ticketApprovals = [];
        /** @var array<int, string> */
        public array $procurementGates = [];
        /** @var list<string> */
        public array $executedSql = [];

        public function __construct() {}
        public function beginTransaction(): bool { $this->txActive = true; return true; }
        public function commit(): bool { $this->txActive = false; return true; }
        public function rollBack(): bool { $this->txActive = false; return true; }
        public function inTransaction(): bool { return $this->txActive; }
        public function lastInsertId(?string $name = null): string { return '1'; }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $pdo = $this;
            return new class($pdo, $query) extends PDOStatement {
                private int $affected = 0;
                private mixed $scalarResult = false;

                public function __construct(private Wave2MockPdo $pdo, private string $sql) {}

                public function execute(?array $params = null): bool
                {
                    $params ??= [];
                    $this->pdo->executedSql[] = $this->sql;
                    $this->affected = 0;
                    $this->scalarResult = false;

                    // 1. Atomic TOTP time step claim (SEC-05)
                    if (str_contains($this->sql, 'SET `last_totp_time_step` = :step_new')) {
                        $uid = (int) ($params[':id'] ?? 0);
                        $newStep = (int) ($params[':step_new'] ?? 0);
                        $cmpStep = (int) ($params[':step_cmp'] ?? 0);
                        if (isset($this->pdo->users[$uid])) {
                            $cur = $this->pdo->users[$uid]['last_totp_time_step'];
                            if ($cur === null || $cur < $cmpStep) {
                                $this->pdo->users[$uid]['last_totp_time_step'] = $newStep;
                                $this->affected = 1;
                            }
                        }
                        return true;
                    }

                    // 2. Recovery codes read + CAS update (ARCH-10)
                    if (str_contains($this->sql, 'SELECT `totp_recovery_codes_hash` FROM `users`')) {
                        $uid = (int) ($params[':id'] ?? 0);
                        $this->scalarResult = $this->pdo->users[$uid]['totp_recovery_codes_hash'] ?? false;
                        return true;
                    }
                    if (str_contains($this->sql, 'SET `totp_recovery_codes_hash` = :recovery_codes')) {
                        $uid = (int) ($params[':id'] ?? 0);
                        $expected = (string) ($params[':expected_codes'] ?? '');
                        if (isset($this->pdo->users[$uid]) && $this->pdo->users[$uid]['totp_recovery_codes_hash'] === $expected) {
                            $this->pdo->users[$uid]['totp_recovery_codes_hash'] = (string) ($params[':recovery_codes'] ?? '');
                            $this->affected = 1;
                        }
                        return true;
                    }

                    // 3. Atomic ticket_approvals decision / cancel (SEC-05)
                    if (str_contains($this->sql, 'UPDATE `ticket_approvals`')) {
                        $aid = (int) ($params[':id'] ?? 0);
                        $expected = (string) ($params[':expected_status'] ?? '');
                        if (isset($this->pdo->ticketApprovals[$aid]) && $this->pdo->ticketApprovals[$aid] === $expected) {
                            $this->pdo->ticketApprovals[$aid] = (string) ($params[':status'] ?? '');
                            $this->affected = 1;
                        }
                        return true;
                    }

                    // 4. Atomic app_procurement_gate_instances decision (SEC-05)
                    if (str_contains($this->sql, 'UPDATE app_procurement_gate_instances')) {
                        $gid = (int) ($params[':id'] ?? 0);
                        $actionable = ['pending', 'in_review', 'clarification_requested', 'locked'];
                        if (isset($this->pdo->procurementGates[$gid]) && in_array($this->pdo->procurementGates[$gid], $actionable, true)) {
                            $this->pdo->procurementGates[$gid] = (string) ($params[':status'] ?? '');
                            $this->affected = 1;
                        }
                        return true;
                    }

                    return true;
                }

                public function rowCount(): int
                {
                    return $this->affected;
                }

                public function fetchColumn(int $column = 0): mixed
                {
                    return $this->scalarResult;
                }
            };
        }
    }
}

/**
 * Regressionstest-Suite für Compliance-Audit Welle 2
 * (SEC-03..SEC-14, AI-02..AI-05, AI-07, ARCH-01, ARCH-05..ARCH-11).
 */
final class ComplianceAuditWave2HardeningTest
{
    private int $assertions = 0;
    private string $rootDir;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-11-15 12:00:00', new DateTimeZone('UTC'));
            }
        };
    }

    public function runAll(): void
    {
        $this->testMacroDtoDefaultsAndSystemAdminIsolation();
        $this->testLicenseUnassignCrossLicenseIdorBlocked();
        $this->testAtomicTotpReplayAndServiceManagedRecoveryCodes();
        $this->testAtomicApprovalAndProcurementGateUpdatesThrowConflict();
        $this->testRoleDeleteAndModuleReviewDualControlParity();
        $this->testVulnerabilityHttpClientCaAllowlistAndHeaderSanitization();
        $this->testDemoModeBlocksVulnerabilityAndSbomWrites();
        $this->testOidcSecretReuseRejectsPathChange();
        $this->testPasswordLengthCapBeforeVerify();
        $this->testProcurementAiFailsClosedWithoutServiceCenter();
        $this->testAiAssistedAuditFlagsAcrossAllThreePaths();
        $this->testMultiDbmsPortabilityAndTransferOrderInvariants();

        echo "[OK] ComplianceAuditWave2HardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testMacroDtoDefaultsAndSystemAdminIsolation(): void
    {
        $c1 = new CreateCannedResponseDto(null, 'Allgemein', 'T', null, 'C', 10);
        $u1 = new UpdateCannedResponseDto(1, null, 'Allgemein', 'T', null, 'C', 10);
        $c2 = new CreateTicketMacroDto(null, 'M', null, [], 10);
        $u2 = new UpdateTicketMacroDto(1, null, 'M', null, [], 10);

        $this->assertSame(UserRole::REQUESTER, $c1->actorRole, 'SEC-03: CreateCannedResponseDto Default ist REQUESTER');
        $this->assertSame(UserRole::REQUESTER, $u1->actorRole, 'SEC-03: UpdateCannedResponseDto Default ist REQUESTER');
        $this->assertSame(UserRole::REQUESTER, $c2->actorRole, 'SEC-03: CreateTicketMacroDto Default ist REQUESTER');
        $this->assertSame(UserRole::REQUESTER, $u2->actorRole, 'SEC-03: UpdateTicketMacroDto Default ist REQUESTER');
    }

    private function testLicenseUnassignCrossLicenseIdorBlocked(): void
    {
        $pdo = new Wave2MockPdo();
        $now = $this->clock->now();

        $unassignedIds = [];
        $licenseRepo = new class($pdo, $now, $unassignedIds) extends SoftwareLicenseRepository {
            /** @param list<int> $unassignedIds */
            public function __construct(PDO $pdo, private DateTimeImmutable $now, private array &$unassignedIds)
            {
                parent::__construct($pdo);
            }
            public function getAssignmentById(int $assignmentId): ?LicenseAssignment
            {
                if ($assignmentId !== 77) {
                    return null;
                }
                return new LicenseAssignment(
                    id: 77,
                    licenseId: 500,
                    userId: 12,
                    ciItemId: null,
                    assignedAt: $this->now,
                );
            }
            public function unassign(int $assignmentId): bool
            {
                $this->unassignedIds[] = $assignmentId;
                return true;
            }
        };

        $auditRepo = new class($pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };

        $service = new LicenseComplianceService($pdo, $licenseRepo, $auditRepo);

        // Fremde Lizenz-ID (#999 statt #500) muss blockiert werden (SEC-04)
        $blocked = false;
        try {
            $service->unassignLicense(77, actorUserId: 1, expectedLicenseId: 999);
        } catch (NotFoundException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'SEC-04: Cross-License unassignLicense wird mit NotFoundException blockiert');
        $this->assertSame([], $unassignedIds, 'SEC-04: Bei Lizenz-Mismatch wird keine Zuweisung entfernt');

        // Passende Lizenz-ID (#500) funktioniert
        $service->unassignLicense(77, actorUserId: 1, expectedLicenseId: 500);
        $this->assertSame([77], $unassignedIds, 'SEC-04: Passende licenseId erlaubt das Entfernen der Zuweisung');
    }

    private function testAtomicTotpReplayAndServiceManagedRecoveryCodes(): void
    {
        $pdo = new Wave2MockPdo();
        $userRepo = new UserRepository($pdo);
        $recordedAudits = [];
        $auditRepo = new class($pdo, $recordedAudits) extends AuditLogRepository {
            /** @param list<RecordAuditLogDto> $audits */
            public function __construct(PDO $pdo, private array &$audits) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->audits[] = $dto;
                return count($this->audits);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);
        $totp = new TotpService($pdo, $userRepo, $auditLogger, $this->clock, new AssetLabelService());

        $secret = $totp->generateSecret();
        $encSecret = Crypto::encrypt($secret);
        $plainRc = 'abcd-1234-ef56-7890';
        $rcHash = $totp->hashRecoveryCode($plainRc);
        $rcJson = json_encode([$rcHash], JSON_THROW_ON_ERROR);

        $pdo->users[1] = [
            'last_totp_time_step'      => null,
            'totp_recovery_codes_hash' => $rcJson,
        ];

        $user = new User(
            id: 1, roleId: 3, role: UserRole::AGENT, roleName: 'Agent',
            username: 'mfa_agent', email: 'mfa@example.org', passwordHash: 'h',
            firstName: 'Mfa', lastName: 'Agent', department: null, phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
            totpSecretEncrypted: $encSecret, totpEnabled: true, totpRecoveryCodesHash: $rcJson,
            roleSlug: 'agent',
        );

        $otp = $totp->generateOtp($secret);
        $firstOk = $totp->verifyLoginTotp($user, $otp, '127.0.0.1', 'UnitTest');
        $replayOk = $totp->verifyLoginTotp($user, $otp, '127.0.0.1', 'UnitTest');

        $this->assertTrue($firstOk, 'SEC-05: Erstmaliger TOTP-Code wird akzeptiert');
        $this->assertTrue(!$replayOk, 'SEC-05: Replay desselben TOTP-Codes wird atomar über last_totp_time_step abgelehnt');
        $this->assertTrue(($pdo->users[1]['last_totp_time_step'] ?? 0) > 0, 'SEC-05: last_totp_time_step atomar aktualisiert');

        // Recovery-Code-Verbrauch läuft transaktional über TotpService (ARCH-10)
        $rcFirst = $totp->verifyLoginTotp($user, $plainRc, '127.0.0.1', 'UnitTest');
        $rcSecond = $totp->verifyLoginTotp($user, $plainRc, '127.0.0.1', 'UnitTest');
        $this->assertTrue($rcFirst, 'ARCH-10: Gültiger Recovery-Code wird einmalig akzeptiert');
        $this->assertTrue(!$rcSecond, 'ARCH-10: Bereits verbrauchter Recovery-Code wird abgelehnt');
        $this->assertSame('[]', $pdo->users[1]['totp_recovery_codes_hash'], 'ARCH-10: Recovery-Code-Liste wurde per CAS geleert');
    }

    private function testAtomicApprovalAndProcurementGateUpdatesThrowConflict(): void
    {
        $pdo = new Wave2MockPdo();
        $pdo->ticketApprovals[10] = ApprovalStatus::PENDING->value;

        $cmdbRepo = new CmdbRepository($pdo);
        $now = $this->clock->now();
        $cmdbRepo->updateApprovalDecision(10, ApprovalStatus::APPROVED, 'OK', 2, $now, 2, false);
        $this->assertSame(ApprovalStatus::APPROVED->value, $pdo->ticketApprovals[10], 'SEC-05: Erste Entscheidung setzt Status auf approved');

        $approvalConflict = false;
        try {
            $cmdbRepo->updateApprovalDecision(10, ApprovalStatus::REJECTED, 'Race', 3, $now, 3, false);
        } catch (ConflictException) {
            $approvalConflict = true;
        }
        $this->assertTrue($approvalConflict, 'SEC-05: Zweite parallele Entscheidung auf ticket_approvals wirft ConflictException');

        $cancelConflict = false;
        try {
            $cmdbRepo->cancelApproval(10, 1, 'Zu spät', $now);
        } catch (ConflictException) {
            $cancelConflict = true;
        }
        $this->assertTrue($cancelConflict, 'SEC-05: Stornierung einer bereits entschiedenen Genehmigung wirft ConflictException');

        $pdo->procurementGates[20] = ProcurementGateStatus::PENDING->value;
        $gateRepo = new AppProcurementGateRepository($pdo);
        $gateRepo->updateDecision(20, ProcurementGateStatus::APPROVED, [], null, 'OK', false, [], 2, null, '2026-11-15 12:00:00', '2026-11-15 12:00:00');
        $this->assertSame(ProcurementGateStatus::APPROVED->value, $pdo->procurementGates[20], 'SEC-05: Erstes Gate-Update erfolgreich');

        $gateConflict = false;
        try {
            $gateRepo->updateDecision(20, ProcurementGateStatus::REJECTED, [], null, 'Race', false, [], 3, null, '2026-11-15 12:00:00', '2026-11-15 12:00:00');
        } catch (ConflictException) {
            $gateConflict = true;
        }
        $this->assertTrue($gateConflict, 'SEC-05: Zweite Entscheidung auf bereits abgeschlossenem Procurement-Gate wirft ConflictException');
    }

    private function testRoleDeleteAndModuleReviewDualControlParity(): void
    {
        $pdo = new Wave2MockPdo();
        $now = $this->clock->now();

        $privRole = new Role(99, 'custom_sec_admin', 'Custom Sec Admin', null, false, UserRole::ADMIN, $now, ['role.manage']);
        $roleRepo = new class($pdo, $privRole) extends RoleRepository {
            public function __construct(PDO $pdo, private Role $r) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return $id === 99 ? $this->r : null; }
            public function countAssignedUsers(int $roleId): int { return 0; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['role.manage']; }
        };
        $permRepo = new class($pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array { return ['role.manage']; }
        };
        $nonSysAdminUserRepo = new class($pdo, $now) extends UserRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?User
            {
                return new User(
                    id: $id, roleId: 50, role: UserRole::ADMIN, roleName: 'Custom Admin',
                    username: 'fake_admin', email: 'fake@example.org', passwordHash: 'h',
                    firstName: 'Fake', lastName: 'Admin', department: null, phone: null,
                    isActive: true, isAnonymized: false, anonymizedAt: null,
                    failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
                    createdAt: $this->now, updatedAt: $this->now,
                    roleSlug: 'custom_admin_not_system',
                );
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.work']; }
        };
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        }, $this->clock);

        $roleSvc = new RoleService($pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, null, $nonSysAdminUserRepo);
        $roleDeleteBlocked = false;
        try {
            $roleSvc->deleteRole(99, actorUserId: 7, ipAddress: '127.0.0.1', userAgent: 'UnitTest');
        } catch (AuthorizationException) {
            $roleDeleteBlocked = true;
        }
        $this->assertTrue($roleDeleteBlocked, 'SEC-07: RoleService::deleteRole blockiert Löschen privilegierter Rollen für Nicht-System-Admins');

        $pendingReq = new ModuleActivationRequest(
            id: 300, module: SystemModule::CMDB, requestedState: false,
            reason: 'Test', requestedByUserId: 1, status: ModuleRequestStatus::PENDING,
            reviewedByUserId: null, reviewedAt: null, reviewComment: null,
            createdAt: $now, updatedAt: $now,
        );
        $modRepo = new class($pdo, $pendingReq) extends ModuleRepository {
            public function __construct(PDO $pdo, private ModuleActivationRequest $req) { parent::__construct($pdo); }
            public function findRequestById(int $id): ?ModuleActivationRequest { return $this->req; }
        };
        $modSvc = new ModuleManagementService($pdo, $modRepo, $auditLogger, $this->clock, $nonSysAdminUserRepo);
        $modReviewBlocked = false;
        try {
            $modSvc->reviewStateChange(new ReviewModuleStateChangeDto(
                requestId: 300, reviewerUserId: 7, decision: ModuleRequestStatus::APPROVED, comment: 'Unberechtigt'
            ));
        } catch (AuthorizationException) {
            $modReviewBlocked = true;
        }
        $this->assertTrue($modReviewBlocked, 'SEC-07: ModuleManagementService::reviewStateChange lehnt unberechtigten Reviewer im Service-Layer ab');
    }

    private function testVulnerabilityHttpClientCaAllowlistAndHeaderSanitization(): void
    {
        $caBlocked = false;
        try {
            VulnerabilityHttpClient::resolveAllowedCaCertPath('/etc/passwd');
        } catch (ValidationException) {
            $caBlocked = true;
        }
        $this->assertTrue($caBlocked, 'SEC-09: VulnerabilityHttpClient blockiert CA-Pfad außerhalb der Allowlist (/etc/passwd)');

        $crlfBlocked = false;
        try {
            VulnerabilityHttpClient::sanitizeHeaders(["X-Custom: ok\r\nX-Injected: evil"]);
        } catch (ValidationException) {
            $crlfBlocked = true;
        }
        $this->assertTrue($crlfBlocked, 'SEC-09: VulnerabilityHttpClient blockiert CRLF in ausgehenden HTTP-Headern');

        $cleanHeaders = VulnerabilityHttpClient::sanitizeHeaders(['Accept: application/json', '  ']);
        $this->assertSame(['Accept: application/json'], $cleanHeaders, 'SEC-09: Gültige HTTP-Header bleiben erhalten');
    }

    private function testDemoModeBlocksVulnerabilityAndSbomWrites(): void
    {
        $prevDemo = $_ENV['APP_DEMO_MODE'] ?? null;
        $_ENV['APP_DEMO_MODE'] = 'true';
        putenv('APP_DEMO_MODE=true');
        try {
            $this->assertTrue(DemoMode::isReadOnlyIntegrationPath('/admin/vulnerabilities'), 'SEC-11: /admin/vulnerabilities ist im Demo-Modus schreibgeschützt');
            $this->assertTrue(DemoMode::isBlockedIntegrationRequest('POST', '/admin/vulnerabilities/feeds'), 'SEC-11: POST /admin/vulnerabilities/feeds blockiert');
            $this->assertTrue(!DemoMode::isBlockedIntegrationRequest('GET', '/admin/vulnerabilities'), 'SEC-11: GET /admin/vulnerabilities bleibt lesbar');
            $this->assertTrue(DemoMode::isBlockedIntegrationRequest('POST', '/api/v1/vulnerabilities/ingest'), 'SEC-11: POST /api/v1/vulnerabilities/ingest blockiert');
            $this->assertTrue(DemoMode::isBlockedIntegrationRequest('POST', '/api/v1/cmdb/sbom/ingest'), 'SEC-11: POST /api/v1/cmdb/sbom/ingest blockiert');
            $this->assertTrue(DemoMode::isBlockedIntegrationRequest('POST', '/api/v1/cmdb/cis/42/sbom'), 'SEC-11: POST /api/v1/cmdb/cis/42/sbom blockiert');
            $this->assertTrue(DemoMode::isBlockedIntegrationRequest('POST', '/cmdb/42/sbom/osv-sync'), 'SEC-11: POST /cmdb/42/sbom/osv-sync blockiert');
        } finally {
            if ($prevDemo === null) {
                unset($_ENV['APP_DEMO_MODE']);
                putenv('APP_DEMO_MODE');
            } else {
                $_ENV['APP_DEMO_MODE'] = $prevDemo;
                putenv('APP_DEMO_MODE=' . $prevDemo);
            }
        }
    }

    private function testOidcSecretReuseRejectsPathChange(): void
    {
        $ref = new ReflectionMethod(\App\Controllers\Admin\OidcSecurityController::class, 'isOidcSecretReuseSafe');
        $ref->setAccessible(true);
        $ctrl = (new ReflectionClass(\App\Controllers\Admin\OidcSecurityController::class))->newInstanceWithoutConstructor();

        $sameTenant = $ref->invoke(
            $ctrl,
            'https://login.microsoftonline.com/tenant-a/v2.0/',
            'client-1',
            'https://login.microsoftonline.com/tenant-a/v2.0',
            'client-1'
        );
        $diffTenant = $ref->invoke(
            $ctrl,
            'https://login.microsoftonline.com/tenant-a/v2.0',
            'client-1',
            'https://login.microsoftonline.com/attacker-tenant/v2.0',
            'client-1'
        );

        $this->assertTrue($sameTenant === true, 'SEC-09: Identischer OIDC-Discovery-Pfad (mit/ohne Slash) erlaubt Secret-Reuse');
        $this->assertTrue($diffTenant === false, 'SEC-09: Geänderter OIDC-Discovery-Pfad blockiert Secret-Reuse (Anti-Credential-Rebinding)');
    }

    private function testPasswordLengthCapBeforeVerify(): void
    {
        $srcUser = (string) file_get_contents($this->rootDir . '/app/Services/UserService.php');
        $srcMfa = (string) file_get_contents($this->rootDir . '/app/Controllers/ProfileMfaController.php');

        $this->assertTrue(
            str_contains($srcUser, 'strlen($dto->currentPassword) > AuthService::MAX_PASSWORD_BYTES'),
            'SEC-12: UserService::changePassword begrenzt currentPassword vor password_verify auf MAX_PASSWORD_BYTES'
        );
        $this->assertTrue(
            substr_count($srcMfa, 'strlen($password) > AuthService::MAX_PASSWORD_BYTES') >= 2,
            'SEC-12: ProfileMfaController begrenzt password vor password_verify in disable() und regenerateRecoveryCodes()'
        );
    }

    private function testProcurementAiFailsClosedWithoutServiceCenter(): void
    {
        $pdo = new Wave2MockPdo();
        $now = $this->clock->now();

        $taskRepo = new class($pdo, $now) extends \App\Repositories\AiTaskConfigurationRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $task): ?AiTaskConfiguration
            {
                return new AiTaskConfiguration(
                    id: 1, task: $task, isEnabled: true, provider: LlmProvider::OPENAI_COMPATIBLE,
                    apiUrl: null, modelName: 'gpt-4o-mini', temperature: 0.2, maxTokens: 512,
                    timeoutSeconds: 3, systemPrompt: 'Extract JSON',
                    createdAt: $this->now, updatedAt: $this->now,
                );
            }
        };
        $llmRepo = new class($pdo, $now) extends \App\Repositories\LlmConfigurationRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findConfig(): ?LlmConfiguration
            {
                return new LlmConfiguration(
                    id: 1, isEnabled: true, provider: LlmProvider::OPENAI_COMPATIBLE,
                    apiUrl: 'https://api.openai.com/v1', modelName: 'gpt-4o-mini',
                    apiKey: Crypto::encrypt('sk-test'), timeoutSeconds: 3, temperature: 0.2,
                    systemPrompt: null, lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
                    createdAt: $this->now, updatedAt: $this->now,
                );
            }
        };
        $modSvc = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        }, $this->clock);

        $aiConfig = new AiConfigurationService($pdo, $taskRepo, $llmRepo, new OllamaClient(), $auditLogger, $modSvc, $this->clock);

        // Alle aktiven Service-Center sind vertraulich -> Cloud-LLM muss ohne serviceCenterId blockieren!
        $confidentialOnlyScRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter
            {
                return new ServiceCenter(id: $id, slug: 'hr', codePrefix: 'HR', name: 'HR', isConfidential: true, isActive: true, aiEnabled: true);
            }
            public function findAllActive(): array
            {
                return [$this->findById(1)];
            }
        };

        $procRepo = new AppProcurementRepository($pdo);
        $svc = new AppProcurementAiAssistantService($pdo, $aiConfig, $procRepo, $confidentialOnlyScRepo, new OllamaClient());

        $res = $svc->analyzeDocumentsForSchema(new AnalyzeProcurementDocumentsRequestDto(
            procurementId: null,
            blueprintId: null,
            gateInstanceId: null,
            targetContext: 'intake',
            targetFormSchema: [],
            attachmentIds: [],
            inlineDocumentText: 'Produktblatt TestApp v2.0',
            inlineDocumentName: 'blatt.txt',
            serviceCenterId: null,
        ));

        $this->assertTrue(!$res->success && $res->modelUsed === 'blocked', 'AI-03: Externes Cloud-LLM wird fail-closed blockiert wenn serviceCenterId fehlt und kein öffentliches KI-Center existiert');
    }

    private function testAiAssistedAuditFlagsAcrossAllThreePaths(): void
    {
        $kbDto = new CreateKbArticleDto('Titel', 'IT', 'Inhalt', null, false, 1, null, true);
        $procDto = new CreateProcurementRequestDto(1, 'Antrag', 'App', 'Vendor', ApplicationDeploymentModel::SAAS, 1, aiAssisted: true);
        $triDto = new TriageAdvisoryDto(1, VulnerabilityAdvisoryTriageStatus::AFFECTED, 'Begründung', [], 1, aiAssisted: true);

        $this->assertTrue($kbDto->aiAssisted === true, 'AI-07: CreateKbArticleDto trägt aiAssisted-Flag');
        $this->assertTrue($procDto->aiAssisted === true, 'AI-07: CreateProcurementRequestDto trägt aiAssisted-Flag');
        $this->assertTrue($triDto->aiAssisted === true, 'AI-07: TriageAdvisoryDto trägt aiAssisted-Flag');
        $this->assertTrue(
            str_contains((string) file_get_contents($this->rootDir . '/app/Services/KnowledgeBaseService.php'), "'ai_assisted' => \$dto->aiAssisted"),
            'AI-07: KnowledgeBaseService schreibt ai_assisted ins Audit-Log'
        );
        $this->assertTrue(
            str_contains((string) file_get_contents($this->rootDir . '/app/Services/AppProcurementService.php'), "'ai_assisted'      => \$dto->aiAssisted"),
            'AI-07: AppProcurementService schreibt ai_assisted ins Audit-Log'
        );
        $this->assertTrue(
            str_contains((string) file_get_contents($this->rootDir . '/app/Services/VulnerabilityTriageService.php'), "'ai_assisted'      => \$dto->aiAssisted"),
            'AI-07: VulnerabilityTriageService schreibt ai_assisted ins Audit-Log'
        );
    }

    private function testMultiDbmsPortabilityAndTransferOrderInvariants(): void
    {
        $order = (new DatabaseMigrationService())->getTableTransferOrder();
        $parentChildPairs = [
            ['org_positions', 'configuration_items'],
            ['org_positions', 'app_procurement_blueprints'],
            ['org_positions', 'app_procurement_requests'],
            ['contracts', 'contract_asset_links'],
            ['contracts', 'software_licenses'],
            ['vulnerability_exclusion_rules', 'vulnerability_advisories'],
            ['vulnerability_advisories', 'vulnerability_findings'],
            ['vulnerability_campaigns', 'vulnerability_campaign_findings'],
            ['vulnerability_findings', 'vulnerability_campaign_findings'],
            ['vulnerability_feed_sources', 'vulnerability_advisory_matches'],
            ['vulnerability_scanner_connectors', 'vulnerability_scan_runs'],
        ];
        foreach ($parentChildPairs as [$parent, $child]) {
            $pIdx = array_search($parent, $order, true);
            $cIdx = array_search($child, $order, true);
            $this->assertTrue(
                $pIdx !== false && $cIdx !== false && $pIdx < $cIdx,
                "ARCH-07: Elterntabelle '{$parent}' steht vor Kindtabelle '{$child}' in TRANSFER_ORDER"
            );
        }

        $sqlsrv022 = (string) file_get_contents($this->rootDir . '/database/migrations/sqlsrv/022_create_password_resets.sql');
        $this->assertTrue(
            !str_contains($sqlsrv022, 'fk_pwreset_created_by] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL'),
            'ARCH-01: sqlsrv/022 verwendet NO ACTION für zweiten FK auf users'
        );

        foreach ([
            'database/migrations/097_add_users_last_totp_time_step.sql',
            'database/migrations/mysql/097_add_users_last_totp_time_step.sql',
            'database/migrations/pgsql/097_add_users_last_totp_time_step.sql',
            'database/migrations/sqlsrv/097_add_users_last_totp_time_step.sql',
        ] as $migRel) {
            $this->assertTrue(is_file($this->rootDir . '/' . $migRel), "SEC-05: Migration {$migRel} existiert");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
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
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ComplianceAuditWave2HardeningTest())->runAll();
}
