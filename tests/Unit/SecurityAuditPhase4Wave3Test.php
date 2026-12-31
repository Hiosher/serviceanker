<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Crypto;
use App\Core\SystemClock;
use App\DTOs\CreateIrmProvisioningConnectorDto;
use App\DTOs\RegularizeCertificationItemDto;
use App\DTOs\UpdateIrmProvisioningConnectorDto;
use App\Enums\ApprovalStatus;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmConnectorAuthType;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\LlmProvider;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Enums\WebhookPayloadFormat;
use App\Enums\WebhookStatus;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmProvisioningConnector;
use App\Models\IrmTargetSystemSnapshot;
use App\Models\LlmConfiguration;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Models\UserDeputy;
use App\Models\WebhookQueueItem;
use App\Models\WebhookSubscription;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Repositories\VulnerabilityAdvisoryRepository;
use App\Services\AppProcurementBlueprintService;
use App\Services\AuditLoggerService;
use App\Services\BareMetalSetupService;
use App\Services\ImportExport\JsonParser;
use App\Services\IrmProvisioningConnectorService;
use App\Services\IrmService;
use App\Services\IrmTargetSystemService;
use App\Services\ProcurementDocumentExtractorService;
use App\Services\UserDeputyService;
use App\Services\Vulnerability\CsafFeedAdapter;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\Wave3CapturingStmt')) {
    final class Wave3CapturingStmt extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows;
        private int $rowCountVal;

        /**
         * @param list<array<string, mixed>> $rows
         */
        public function __construct(
            private Wave3CapturingPdo $owner,
            private string $sql,
            array $rows = [],
            int $rowCountVal = 1,
        ) {
            $this->rows = $rows;
            $this->rowCountVal = $rowCountVal;
        }

        public function execute(?array $params = null): bool
        {
            $this->owner->executed[] = ['sql' => $this->sql, 'params' => $params ?? []];
            if ($this->owner->resolver !== null) {
                $resolved = ($this->owner->resolver)($this->sql, $params ?? []);
                if (is_array($resolved)) {
                    $this->rows = $resolved;
                }
            }
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            return array_shift($this->rows) ?? false;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            $out = $this->rows;
            $this->rows = [];
            return $out;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            $row = array_shift($this->rows);
            if (!is_array($row)) {
                return false;
            }
            $vals = array_values($row);
            return $vals[$column] ?? false;
        }

        public function rowCount(): int
        {
            return $this->rowCountVal;
        }
    }

    final class Wave3CapturingPdo extends PDO
    {
        /** @var list<array{sql: string, params: array<string, mixed>}> */
        public array $executed = [];
        /** @var (callable(string, array<string, mixed>): list<array<string, mixed>>)|null */
        public $resolver = null;
        public int $nextRowCount = 1;
        public int $lastId = 1;
        private bool $inTx = false;

        /**
         * @param (callable(string, array<string, mixed>): list<array<string, mixed>>)|null $resolver
         */
        public function __construct(?callable $resolver = null)
        {
            $this->resolver = $resolver;
        }

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string { return (string) $this->lastId++; }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new Wave3CapturingStmt($this, $query, [], $this->nextRowCount);
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $stmt = new Wave3CapturingStmt($this, $query, [], $this->nextRowCount);
            $stmt->execute();
            return $stmt;
        }
    }
}

/**
 * Defensive Regressionstests für Sicherheits-Audit Phase 4 – Welle 3
 * (`SA-M01`–`SA-M03`, `SA-M05`–`SA-M21`, `SA-I02`, `SA-I03`).
 */
final class SecurityAuditPhase4Wave3Test
{
    private int $assertions = 0;
    private string $rootDir;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        $this->now = new DateTimeImmutable('2026-12-27 12:00:00', new DateTimeZone('UTC'));
    }

    public function runAll(): void
    {
        echo "⏳ Starte Regressionstests für Sicherheits-Audit Welle 3...\n";

        $this->testSaM01RoleSlugAndPermissionChecks();
        $this->testSaM02DeputyLiveRoleFilterAndToggleRevalidation();
        $this->testSaM03RaceConditionProtections();
        $this->testSaM05AuditTrailAndSnapshotIntegrity();
        $this->testSaM06IrmConnectorAntiRebindingAndHeaderDenylist();
        $this->testSaM07CrossOriginCredentialIsolation();
        $this->testSaM08AndSaM09TargetScAndVexScoping();
        $this->testSaM10FailClosedSecretDecryption();
        $this->testSaM11CmdbMachineApiRateLimitAndReplay();
        $this->testSaM12AndSaM13CmdbEnumerationAndCatalogScoping();
        $this->testSaM14AndSaM15ProblemMimDashboardAndInternalComments();
        $this->testSaM16AndSaM17AiPolicyAndStatusBroadcastHardening();
        $this->testSaM18DosProtectionAndJsonParserLimits();
        $this->testSaM19AndSaI02BlueprintDesignerSyntaxAndValidation();
        $this->testSaM20AndSaM21WebserverAndCicdHardening();
        $this->testSaI03KpiControllerPropertyFix();

        echo "✅ [OK] SecurityAuditPhase4Wave3Test: Alle {$this->assertions} Assertions bestanden.\n";
    }

    private function makeUser(int $id, UserRole $role, string $slug, bool $active = true, bool $anon = false): User
    {
        return new User(
            id: $id, roleId: $id, role: $role, roleName: ucfirst($slug),
            username: 'u' . $id, email: "u{$id}@example.test", passwordHash: 'x',
            firstName: 'First', lastName: 'Last', department: null, phone: null,
            isActive: $active, isAnonymized: $anon, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $this->now, updatedAt: $this->now, roleSlug: $slug,
        );
    }

    private function testSaM01RoleSlugAndPermissionChecks(): void
    {
        $ccSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/ChangeController.php');
        $this->assertFalse(str_contains($ccSrc, "Session::get('base_role'"), 'SA-M01: ChangeController liest nicht mehr base_role statt role_slug');
        $this->assertFalse(str_contains($ccSrc, "in_array(\$roleSlug, ['admin', 'teamlead']"), 'SA-M01: ChangeController enthält keinen hartcodierten teamlead-Bypass');

        $uiSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/UserUiPreferenceApiController.php');
        $this->assertFalse(str_contains($uiSrc, "Session::get('base_role'"), 'SA-M01: UserUiPreferenceApiController prüft nicht mehr base_role === admin');
        $this->assertTrue(str_contains($uiSrc, 'Session::isReadOnlyRevisor()'), 'SA-M01: UserUiPreferenceApiController nutzt Session::isReadOnlyRevisor()');
    }

    private function testSaM02DeputyLiveRoleFilterAndToggleRevalidation(): void
    {
        $pdo = new Wave3CapturingPdo();
        $repo = new UserDeputyRepository($pdo);
        $repo->findDeputiesForUser(10, onlyActive: true);
        $sql1 = $pdo->executed[0]['sql'] ?? '';
        $this->assertTrue(str_contains($sql1, "r_dep.base_role <> 'revisor'"), 'SA-M02: findDeputiesForUser(onlyActive) filtert Revisor aus');
        $this->assertTrue(str_contains($sql1, 'dep.is_active = 1'), 'SA-M02: findDeputiesForUser(onlyActive) filtert inaktive Stellvertreter aus');

        $pdo->executed = [];
        $repo->findPrincipalsForDeputy(20, onlyActive: true);
        $sql2 = $pdo->executed[0]['sql'] ?? '';
        $this->assertTrue(str_contains($sql2, "r_dep.base_role <> 'revisor'"), 'SA-M02: findPrincipalsForDeputy(onlyActive) filtert Revisor aus');

        // toggleDeputy blockiert Reaktivierung eines zum Revisor herabgestuften Stellvertreters
        $principal = $this->makeUser(10, UserRole::TEAMLEAD, 'teamlead');
        $demotedDeputy = $this->makeUser(20, UserRole::REVISOR, 'revisor');
        $inactiveRecord = new UserDeputy(1, 10, 20, null, null, false, $this->now, $this->now);

        $mockDepRepo = new class($pdo, $inactiveRecord) extends UserDeputyRepository {
            public function __construct(PDO $pdo, private UserDeputy $rec) { parent::__construct($pdo); }
            public function findById(int $id): ?UserDeputy { return $id === 1 ? $this->rec : null; }
        };
        $mockUserRepo = new class($pdo, $principal, $demotedDeputy) extends UserRepository {
            public function __construct(PDO $pdo, private User $p, private User $d) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === 10 ? $this->p : ($id === 20 ? $this->d : null); }
        };
        $svc = new UserDeputyService($mockDepRepo, $mockUserRepo, new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()), new SystemClock(), $pdo);

        $blockedToggle = false;
        try {
            $svc->toggleDeputy(1, 10, 10);
        } catch (ValidationException) {
            $blockedToggle = true;
        }
        $this->assertTrue($blockedToggle, 'SA-M02: toggleDeputy blockiert Reaktivierung eines zum Revisor degradierten Stellvertreters');
    }

    private function testSaM03RaceConditionProtections(): void
    {
        // 1. Atomares failed_login_attempts Increment
        $pdo = new Wave3CapturingPdo(static function (string $sql): array {
            if (str_contains($sql, 'SELECT `failed_login_attempts`')) {
                return [['failed_login_attempts' => 5, 'locked_until' => '2026-12-27 12:15:00']];
            }
            return [];
        });
        $uRepo = new UserRepository($pdo);
        $res = $uRepo->incrementFailedLoginAttempt(7, 5, $this->now->modify('+15 minutes'), 4);
        $this->assertSame(5, $res['attempts'], 'SA-M03: incrementFailedLoginAttempt liefert atomar gezählten Wert zurück');
        $this->assertTrue($res['locked'], 'SA-M03: Konto wird beim 5. Fehlversuch gesperrt');
        $this->assertTrue(str_contains($pdo->executed[0]['sql'], '`failed_login_attempts` = `failed_login_attempts` + 1'), 'SA-M03: SQL nutzt atomares + 1 Increment');

        // 2. ChangeWorkflowRepository::decideApproval wirft ConflictException bei rowCount = 0
        $pdo->executed = [];
        $pdo->nextRowCount = 0;
        $cwRepo = new ChangeWorkflowRepository($pdo);
        $conflict = false;
        try {
            $cwRepo->decideApproval(99, ApprovalStatus::APPROVED, 'OK', 2, $this->now);
        } catch (ConflictException) {
            $conflict = true;
        }
        $this->assertTrue($conflict, 'SA-M03: ChangeWorkflowRepository::decideApproval wirft ConflictException bei Race-Condition');

        // 3. In-TX Post-Check MIN_ACTIVE_ADMINS & Vertraulicher Teamlead-Fallback entfernt
        $usSrc = (string) file_get_contents($this->rootDir . '/app/Services/UserService.php');
        $this->assertTrue(str_contains($usSrc, 'countActiveAdmins() < self::MIN_ACTIVE_ADMINS'), 'SA-M03: UserService führt In-TX Post-Check für MIN_ACTIVE_ADMINS durch');
        $cwfSrc = (string) file_get_contents($this->rootDir . '/app/Services/ChangeWorkflowService.php');
        $this->assertTrue(str_contains($cwfSrc, 'if ($isConfidentialCenter)'), 'SA-M03: ChangeWorkflowService blockiert globalen teamlead-Fallback bei vertraulichen Changes');
    }

    private function testSaM05AuditTrailAndSnapshotIntegrity(): void
    {
        // 1. LDAP MFA-Pending Audit-Action
        $ldapAuthSrc = (string) file_get_contents($this->rootDir . '/app/Services/LdapAuthService.php');
        $this->assertTrue(str_contains($ldapAuthSrc, 'ldap_primary_auth_mfa_pending'), 'SA-M05: LdapAuthService loggt ldap_primary_auth_mfa_pending vor MFA-Abschluss');

        // 2. Snapshot-Löschung blockiert bei Kampagnen-Referenz
        $pdo = new Wave3CapturingPdo();
        $snap = new IrmTargetSystemSnapshot(10, 5, null, 'Snap Q4', 1, '2026-12-01', 'snap.csv', 10, 8, 2, null, $this->now);
        $mockTsRepo = new class($pdo, $snap) extends IrmTargetSystemRepository {
            public function __construct(PDO $pdo, private IrmTargetSystemSnapshot $s) { parent::__construct($pdo); }
            public function findSnapshotById(int $id): ?IrmTargetSystemSnapshot { return $id === 10 ? $this->s : null; }
            public function countCampaignsReferencingSnapshot(int $snapshotId): int { return 1; }
        };
        $tsSvc = new IrmTargetSystemService(
            pdo:              $pdo,
            targetSystemRepo: $mockTsRepo,
            irmRepo:          new IrmRepository($pdo),
            cmdbRepo:         new CmdbRepository($pdo),
            userRepo:         new UserRepository($pdo),
            auditLogger:      new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()),
            clock:            new SystemClock(),
        );
        $blockedSnapDel = false;
        try {
            $tsSvc->deleteSnapshot(10, 1, '10.0.0.5', 'Browser');
        } catch (ValidationException) {
            $blockedSnapDel = true;
        }
        $this->assertTrue($blockedSnapDel, 'SA-M05: Referenzierter Ist-Snapshot darf nicht gelöscht werden');

        // 3. regularizeCertificationItem blockiert CONFORM / bereits entschiedene Items und ungültige Daten
        $irmSrc = (string) file_get_contents($this->rootDir . '/app/Services/IrmService.php');
        $this->assertTrue(str_contains($irmSrc, '$item->deltaStatus !== IrmDeltaStatus::UNAUTHORIZED'), 'SA-M05: regularizeCertificationItem erzwingt UNAUTHORIZED');
        $this->assertTrue(str_contains($irmSrc, '$item->decision !== IrmDecision::PENDING'), 'SA-M05: regularizeCertificationItem erzwingt PENDING');
        $this->assertTrue(str_contains($irmSrc, "createFromFormat('!Y-m-d', \$validUntil)"), 'SA-M05: regularizeCertificationItem erzwingt Y-m-d Datumsformat');
    }

    private function testSaM06IrmConnectorAntiRebindingAndHeaderDenylist(): void
    {
        $pdo = new Wave3CapturingPdo();
        $existing = new IrmProvisioningConnector(
            id: 5, name: 'SAP Connector', ciId: null,
            targetUrl: 'https://prov.example.com/api/v1/grant', httpMethod: 'POST',
            authType: IrmConnectorAuthType::HMAC_SHA256, authHeaderName: null,
            authSecretEncrypted: Crypto::encrypt('hmac-top-secret'), timeoutSeconds: 10,
            isActive: true, lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
            createdAt: $this->now, updatedAt: $this->now,
        );
        $mockConnRepo = new class($pdo, $existing) extends IrmProvisioningConnectorRepository {
            public function __construct(PDO $pdo, private IrmProvisioningConnector $c) { parent::__construct($pdo); }
            public function findById(int $id): ?IrmProvisioningConnector { return $id === 5 ? $this->c : null; }
        };
        $svc = new IrmProvisioningConnectorService(
            pdo:                 $pdo,
            connectorRepository: $mockConnRepo,
            cmdbRepository:      new CmdbRepository($pdo),
            auditLogger:         new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()),
            clock:               new SystemClock(),
        );

        // 1. Auth-Typ-Downgrade (HMAC -> BEARER) ohne Secret-Neueingabe blockiert!
        $blockedDowngrade = false;
        try {
            $svc->updateConnector(new UpdateIrmProvisioningConnectorDto(
                id: 5, name: 'SAP Connector', ciId: null,
                targetUrl: 'https://prov.example.com/api/v1/grant', httpMethod: 'POST',
                authType: IrmConnectorAuthType::BEARER, authHeaderName: null,
                authSecret: null, clearSecret: false, timeoutSeconds: 10, isActive: true,
            ), 1);
        } catch (ValidationException) {
            $blockedDowngrade = true;
        }
        $this->assertTrue($blockedDowngrade, 'SA-M06: Auth-Typ-Wechsel (hmac_sha256 -> bearer) ohne Secret-Neueingabe blockiert');

        // 2. Verbotener Header-Name (Host / X-ServiceAnker-Signature) wird abgewiesen
        $blockedHostHeader = false;
        try {
            $svc->createConnector(new CreateIrmProvisioningConnectorDto(
                name: 'Bad Header', ciId: null,
                targetUrl: 'https://prov.example.com/api', httpMethod: 'POST',
                authType: IrmConnectorAuthType::API_KEY_HEADER, authHeaderName: 'Host',
                authSecret: 'secret-123', timeoutSeconds: 10, isActive: true,
            ), 1);
        } catch (ValidationException) {
            $blockedHostHeader = true;
        }
        $this->assertTrue($blockedHostHeader, 'SA-M06: Verbotener Header Host wird beim Anlegen abgewiesen');

        // 3. CRLF im Secret wird bereits beim Speichern abgewiesen
        $blockedCrlf = false;
        try {
            $svc->createConnector(new CreateIrmProvisioningConnectorDto(
                name: 'CRLF Secret', ciId: null,
                targetUrl: 'https://prov.example.com/api', httpMethod: 'POST',
                authType: IrmConnectorAuthType::BEARER, authHeaderName: null,
                authSecret: "tok\r\nX-Evil: 1", timeoutSeconds: 10, isActive: true,
            ), 1);
        } catch (ValidationException) {
            $blockedCrlf = true;
        }
        $this->assertTrue($blockedCrlf, 'SA-M06: CRLF im Connector-Secret wird bereits beim Speichern abgewiesen');
    }

    private function testSaM07CrossOriginCredentialIsolation(): void
    {
        $this->assertTrue(CsafFeedAdapter::isSameOrigin('https://wid.cert-bund.de/a', 'https://wid.cert-bund.de:443/b'), 'SA-M07: Identisches Origin inkl. Default-Port 443 erkannt');
        $this->assertFalse(CsafFeedAdapter::isSameOrigin('https://wid.cert-bund.de/a', 'https://evil.example.org/b'), 'SA-M07: Fremder Host als Cross-Origin erkannt');
        $this->assertFalse(CsafFeedAdapter::isSameOrigin('https://wid.cert-bund.de/a', 'http://wid.cert-bund.de/b'), 'SA-M07: Scheme-Downgrade als Cross-Origin erkannt');
        $this->assertFalse(CsafFeedAdapter::isSameOrigin('https://wid.cert-bund.de/a', 'https://wid.cert-bund.de:8443/b'), 'SA-M07: Abweichender Port als Cross-Origin erkannt');

        $defSrc = (string) file_get_contents($this->rootDir . '/app/Services/Vulnerability/DefenderTvmScannerAdapter.php');
        $this->assertTrue(str_contains($defSrc, 'CsafFeedAdapter::isSameOrigin($base, $candidateNext)'), 'SA-M07: DefenderTvmScannerAdapter blockiert Cross-Origin @odata.nextLink');
    }

    private function testSaM08AndSaM09TargetScAndVexScoping(): void
    {
        $vcSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/VulnerabilityController.php');
        $this->assertTrue(str_contains($vcSrc, 'assertCanManageServiceCenter($targetScId, $userId, $roleSlug, $perms)'), 'SA-M08: assignFinding prüft Ziel-Service-Center');
        $this->assertTrue(substr_count($vcSrc, 'resolveReportServiceCenterIds($userId, $roleSlug, $perms)') >= 5, 'SA-M09: reports, exportCsv, exportPdf, exportOpenVex & exportCsafVex nutzen resolveReportServiceCenterIds');

        $mmSrc = (string) file_get_contents($this->rootDir . '/app/Services/MailMonitorService.php');
        $this->assertFalse(str_contains($mmSrc, '$log->serviceCenterId ?? 1'), 'SA-M08: MailMonitorService nutzt keinen SC-1-Fallback');
        $this->assertTrue(str_contains($mmSrc, '$this->checkCenterScope($targetCenter, $actingUserId, $userRole)'), 'SA-M08: MailMonitorService prüft Ziel-SC bei Reprozessierung');

        // VEX Finding-Counts nach allowedServiceCenterIds gefiltert
        $pdo = new Wave3CapturingPdo(static function (string $sql): array {
            if (str_contains($sql, 'FROM `vulnerability_advisories`')) {
                return [[
                    'id' => 1, 'advisory_key' => 'CVE-2026-1', 'title' => 'Test', 'source_type' => 'nvd',
                    'cve_id' => 'CVE-2026-1', 'base_severity' => 'high', 'triage_status' => 'affected',
                    'created_at' => '2026-12-27 10:00:00', 'updated_at' => '2026-12-27 10:00:00',
                ]];
            }
            return [];
        });
        $advRepo = new VulnerabilityAdvisoryRepository($pdo);
        $advRepo->findForVexExport(null, null, false, 100, [1, 3]);
        $this->assertTrue(str_contains($pdo->executed[1]['sql'] ?? '', '`service_center_id` IN (:vsc_0, :vsc_1)'), 'SA-M09: findForVexExport filtert Finding-Zähler nach allowedServiceCenterIds');
    }

    private function testSaM10FailClosedSecretDecryption(): void
    {
        // Korrupter Ciphertext darf NICHT still als null behandelt werden -> resolveSecretTokenOrFail() wirft RuntimeException!
        $item = WebhookQueueItem::fromDatabaseRow([
            'id' => 1, 'subscription_id' => 2, 'event_name' => 'ticket.created',
            'payload_json' => '{}', 'status' => 'queued', 'attempts' => 0,
            'scheduled_at' => '2026-12-27 12:00:00', 'created_at' => '2026-12-27 12:00:00',
            'secret_token' => 'enc:v1:corrupted-invalid-ciphertext',
        ]);
        $this->assertTrue($item->hasStoredSecret(), 'SA-M10: WebhookQueueItem merkt sich vorhandenes verschlüsseltes Secret');
        $threwItem = false;
        try { $item->resolveSecretTokenOrFail(); } catch (RuntimeException) { $threwItem = true; }
        $this->assertTrue($threwItem, 'SA-M10: WebhookQueueItem::resolveSecretTokenOrFail() bricht fail-closed ab');

        $sub = WebhookSubscription::fromDatabaseRow([
            'id' => 2, 'name' => 'Hook', 'target_url' => 'https://hooks.example.com/a',
            'http_method' => 'POST', 'secret_token' => 'enc:v1:corrupted-invalid-ciphertext',
            'subscribed_events' => '["*"]', 'payload_format' => 'generic_json',
            'is_active' => 1, 'created_at' => '2026-12-27 12:00:00',
        ]);
        $this->assertTrue($sub->hasStoredSecret(), 'SA-M10: WebhookSubscription merkt sich verschlüsseltes Secret');
        $threwSub = false;
        try { $sub->resolveSecretTokenOrFail(); } catch (RuntimeException) { $threwSub = true; }
        $this->assertTrue($threwSub, 'SA-M10: WebhookSubscription::resolveSecretTokenOrFail() bricht fail-closed ab');

        $llm = LlmConfiguration::fromDatabaseRow([
            'id' => 1, 'is_enabled' => 1, 'provider' => 'openai_compatible',
            'api_url' => 'https://api.example.com', 'model_name' => 'gpt-4o',
            'api_key' => 'enc:v1:corrupted-invalid-ciphertext',
            'created_at' => '2026-12-27 12:00:00', 'updated_at' => '2026-12-27 12:00:00',
        ]);
        $this->assertTrue($llm->hasStoredApiKey(), 'SA-M10: LlmConfiguration merkt sich verschlüsselten API-Key');
        $threwLlm = false;
        try { $llm->resolveApiKeyOrFail(); } catch (RuntimeException) { $threwLlm = true; }
        $this->assertTrue($threwLlm, 'SA-M10: LlmConfiguration::resolveApiKeyOrFail() bricht fail-closed ab');

        $whSvcSrc = (string) file_get_contents($this->rootDir . '/app/Services/WebhookQueueService.php');
        $this->assertTrue(
            str_contains($whSvcSrc, '$oldPath === $newPath') || str_contains($whSvcSrc, 'UrlSafetyValidator::isSameCredentialTarget('),
            'SA-M10: WebhookQueueService prüft URL-Pfadänderung im Anti-Credential-Rebinding'
        );
    }

    private function testSaM11CmdbMachineApiRateLimitAndReplay(): void
    {
        $discSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/CmdbDiscoveryApiController.php');
        $this->assertTrue(str_contains($discSrc, "RateLimiter::attempt('cmdb_discovery_ingest'"), 'SA-M11: CmdbDiscoveryApiController nutzt RateLimiter');

        $extSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/ExternalCmdbApiController.php');
        $this->assertTrue(str_contains($extSrc, "RateLimiter::attempt('cmdb_external_webhook_ip'"), 'SA-M11: ExternalCmdbApiController nutzt IP-RateLimiter');
        $this->assertTrue(str_contains($extSrc, "RateLimiter::attempt('cmdb_external_webhook_conn'"), 'SA-M11: ExternalCmdbApiController nutzt Pro-Connector-Cooldown');
        $this->assertTrue(str_contains($extSrc, 'X-Webhook-Timestamp'), 'SA-M11: ExternalCmdbApiController validiert X-Webhook-Timestamp');
    }

    private function testSaM12AndSaM13CmdbEnumerationAndCatalogScoping(): void
    {
        $procRepoSrc = (string) file_get_contents($this->rootDir . '/app/Repositories/AppProcurementRepository.php');
        $this->assertTrue(str_contains($procRepoSrc, "status <> 'draft'"), 'SA-M12: findSimilarApplications filtert fremde Entwürfe aus');

        $catApiSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/CategoryApiController.php');
        $this->assertTrue(str_contains($catApiSrc, '$allowedCenterIds'), 'SA-M13: CategoryApiController prüft vertrauliche Service-Center');

        $tsSrc = (string) file_get_contents($this->rootDir . '/app/Services/TicketService.php');
        $this->assertTrue(str_contains($tsSrc, 'if (!$catalogItem->isPublic && !$isStaffCreator)'), 'SA-M13: TicketService blockiert interne Katalogvorlagen (is_public=0) für Endanwender');

        $gsSrc = (string) file_get_contents($this->rootDir . '/app/Services/GlobalSearchService.php');
        $this->assertTrue(str_contains($gsSrc, "'sci.default_service_center_id'"), 'SA-M13: GlobalSearchService scoped Service-Katalog nach Vertraulichkeit');
        $this->assertTrue(str_contains($gsSrc, "'ms.service_center_id'"), 'SA-M13: GlobalSearchService scoped überwachte Services nach Vertraulichkeit');
    }

    private function testSaM14AndSaM15ProblemMimDashboardAndInternalComments(): void
    {
        $pdo = new Wave3CapturingPdo();
        $prRepo = new ProblemRepository($pdo);
        $prRepo->getStatusCounts([1, 2]);
        $this->assertTrue(str_contains($pdo->executed[0]['sql'] ?? '', '`service_center_id` IN (:psc_0, :psc_1)'), 'SA-M14: ProblemRepository::getStatusCounts filtert nach allowedServiceCenterIds');

        $plRepo = new ProblemLinkRepository($pdo);
        $pdo->executed = [];
        $plRepo->getLinkedIncidents(5, [1]);
        $this->assertTrue(str_contains($pdo->executed[0]['sql'] ?? '', 't.service_center_id IN (:lsc_0)'), 'SA-M14: ProblemLinkRepository::getLinkedIncidents filtert nach allowedServiceCenterIds');

        $psSrc = (string) file_get_contents($this->rootDir . '/app/Services/ProblemService.php');
        $this->assertTrue(str_contains($psSrc, 'hasPendingTicketApprovals'), 'SA-M14: ProblemService respektiert offene Ticket-Genehmigungen bei Bulk-Resolve');

        $mimSrc = (string) file_get_contents($this->rootDir . '/app/Services/MajorIncidentService.php');
        $this->assertTrue(str_contains($mimSrc, "assertCanLeadMajorIncidentByTicketId(\$actorUserId, \$mi->ticketId, 'major_incident.update')"), 'SA-M14: MajorIncidentService::togglePinEntry prüft SC-Lead-Mandat');

        $procCtrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/AppProcurementController.php');
        $this->assertTrue(str_contains($procCtrlSrc, '$canSeeInternalComments'), 'SA-M15: AppProcurementController filtert is_internal-Kommentare für reine Antragsteller');
        $this->assertTrue(str_contains($procCtrlSrc, '$canPostInternal'), 'SA-M15: AppProcurementController beschränkt is_internal=1 auf Prüfer/Bearbeiter');
    }

    private function testSaM16AndSaM17AiPolicyAndStatusBroadcastHardening(): void
    {
        $procAiSrc = (string) file_get_contents($this->rootDir . '/app/Services/AppProcurementAiAssistantService.php');
        $this->assertFalse(str_contains($procAiSrc, 'foreach ($activeCenters as $activeCenter)'), 'SA-M16: Kein Cloud-LLM-Bypass mehr bei fehlender service_center_id');

        $taSrc = (string) file_get_contents($this->rootDir . '/app/Services/TicketAiAssistantService.php');
        $posAuth = strpos($taSrc, '$this->assertActorCanAccessTicket($ticket, $actorUserId, true);');
        $posAllowed = strpos($taSrc, 'if (!$this->isAiAllowedForTicket($dto->ticketId))');
        $this->assertTrue($posAuth !== false && $posAllowed !== false && $posAuth < $posAllowed, 'SA-M16: TicketAiAssistantService prüft Autorisierung VOR isAiAllowedForTicket');
        $this->assertTrue(str_contains($taSrc, '[TicketType::INCIDENT, TicketType::SERVICE_REQUEST]'), 'SA-M16: applyTriage beschränkt Typwechsel auf Incident/Service Request');

        $spSrc = (string) file_get_contents($this->rootDir . '/app/Services/StatusPageService.php');
        $this->assertFalse(str_contains($spSrc, "sib.title LIKE :ttitle"), 'SA-M17: StatusPageService entfernt unscharfes LIKE-Auto-Resolve');
        $this->assertTrue(str_contains($spSrc, 'assertActorCanAccessCenterForBroadcast'), 'SA-M17: StatusPageService prüft Broadcast-Vertraulichkeit bei linkTicket');

        $spCtrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/StatusPageController.php');
        $this->assertTrue(str_contains($spCtrlSrc, "RateLimiter::attempt('status_subscribe'"), 'SA-M17: StatusPageController begrenzt Subscribe-Requests');
    }

    private function testSaM18DosProtectionAndJsonParserLimits(): void
    {
        // 1. JsonParser blockiert tiefe Verschachtelung (> 16)
        $tmpJson = sys_get_temp_dir() . '/sa_wave3_deep_' . bin2hex(random_bytes(6)) . '.json';
        $deep = str_repeat('[', 25) . '1' . str_repeat(']', 25);
        file_put_contents($tmpJson, $deep);
        try {
            $parser = new JsonParser();
            $blockedDepth = false;
            try { $parser->parseFile($tmpJson); } catch (RuntimeException) { $blockedDepth = true; }
            $this->assertTrue($blockedDepth, 'SA-M18: JsonParser weist Verschachtelungstiefe > 16 ab');
        } finally {
            @unlink($tmpJson);
        }

        // 2. VulnerabilityFeedSyncService nutzt Streaming-Entpackung getStreamIndex
        $feedSrc = (string) file_get_contents($this->rootDir . '/app/Services/VulnerabilityFeedSyncService.php');
        $this->assertTrue(str_contains($feedSrc, 'getStreamIndex('), 'SA-M18: VulnerabilityFeedSyncService nutzt Streaming-ZIP-Entpackung');

        // 3. ProcurementDocumentExtractorService begrenzt kumulatives PDF-Stream-Budget
        $pdfSrc = (string) file_get_contents($this->rootDir . '/app/Services/ProcurementDocumentExtractorService.php');
        $this->assertTrue(str_contains($pdfSrc, '$maxTotalDecompressedBytes'), 'SA-M18: ProcurementDocumentExtractorService begrenzt kumulatives PDF-Budget');

        // 4. ImportService nutzt atomares .lock-Rename
        $impSrc = (string) file_get_contents($this->rootDir . '/app/Services/ImportService.php');
        $this->assertTrue(str_contains($impSrc, '@rename($metaFile, $metaLockFile)'), 'SA-M18: ImportService schützt staging_token atomar per .lock-Rename');
    }

    private function testSaM19AndSaI02BlueprintDesignerSyntaxAndValidation(): void
    {
        // 1. Serverseitige Integer-Validierung für required_approvals_count & sla_target_minutes
        $bpPdo = new Wave3CapturingPdo();
        $bpSvc = new AppProcurementBlueprintService(
            pdo:                 $bpPdo,
            blueprintRepository: new \App\Repositories\AppProcurementBlueprintRepository($bpPdo),
            auditLogRepository:  new AuditLogRepository($bpPdo),
            clock:               new SystemClock(),
        );
        $blockedXssQuorum = false;
        try {
            $bpSvc->validateStagesAndDag([[
                'stage_key' => 's1', 'stage_title' => 'Stage 1',
                'gates' => [[
                    'gate_key' => 'g1', 'gate_title' => 'Gate 1',
                    'assignee_type' => 'role',
                    'required_approvals_count' => '1"><style>body{display:none}</style>',
                ]],
            ]]);
        } catch (ValidationException) {
            $blockedXssQuorum = true;
        }
        $this->assertTrue($blockedXssQuorum, 'SA-M19: AppProcurementBlueprintService blockiert nicht-numerisches required_approvals_count');

        // 2. JS-Modul hat gültige Syntax und escaped required_approvals_count/sla_target_minutes
        $jsPath = $this->rootDir . '/public/assets/js/modules/procurement_blueprint_designer.js';
        $jsSrc = (string) file_get_contents($jsPath);
        $this->assertTrue(str_contains($jsSrc, 'parseInt(String(g.required_approvals_count'), 'SA-M19: JS zwingt required_approvals_count zu Ganzzahl + esc()');
        $this->assertTrue(str_contains($jsSrc, 'parseInt(String(g.sla_target_minutes'), 'SA-M19: JS zwingt sla_target_minutes zu Ganzzahl + esc()');
        $this->assertFalse(str_contains($jsSrc, "safeContext '-cond-val-select"), 'SA-I02: Syntaxfehler in procurement_blueprint_designer.js behoben');
        $this->assertFalse(str_contains($jsSrc, "(isSelected ? ' is-selected' : '')\" data-key=\""), 'SA-I02: Modal-Dependency-String-Konkatenation in procurement_blueprint_designer.js ist syntaktisch korrekt');
    }

    private function testSaM20AndSaM21WebserverAndCicdHardening(): void
    {
        // SA-M20: Apache/htaccess/web.config
        foreach (['docker/apache-security.conf', 'public/.htaccess'] as $rel) {
            $conf = (string) file_get_contents($this->rootDir . '/' . $rel);
            $this->assertTrue(str_contains($conf, '(?i)^\.(?!well-known(?:/|$))'), "SA-M20: {$rel} nutzt (?i) und Endanker für .well-known");
            $this->assertTrue(str_contains($conf, 'Header always setifempty X-Frame-Options'), "SA-M20: {$rel} nutzt Header always setifempty");
        }
        $webCfg = (string) file_get_contents($this->rootDir . '/public/web.config');
        $this->assertTrue(str_contains($webCfg, '(?!well-known(/|$))'), 'SA-M20: web.config verankert .well-known am Segmentende');

        // SA-M21: GitHub Workflows (job-scoped permissions + Commit-SHA pinning + --proto =https)
        $pagesWf = (string) file_get_contents($this->rootDir . '/.github/workflows/pages.yml');
        $this->assertTrue(str_contains($pagesWf, 'permissions: {}'), 'SA-M21: pages.yml entzieht globale Permissions');
        $this->assertTrue(str_contains($pagesWf, 'actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683'), 'SA-M21: pages.yml pinnt actions/checkout auf 40-Zeichen-SHA');
        $demoWf = (string) file_get_contents($this->rootDir . '/.github/workflows/demo-reset.yml');
        $this->assertTrue(str_contains($demoWf, "--proto '=https'") && str_contains($demoWf, '--config -'), 'SA-M21: demo-reset.yml nutzt --proto =https und --config -');

        // SA-M21: deploy.sh mktemp, generate_db_grants.php is_link+xb+rename, BareMetalSetupService kein APP_KEY-Leak
        $deploySh = (string) file_get_contents($this->rootDir . '/deploy.sh');
        $this->assertTrue(str_contains($deploySh, 'mktemp "${ENV_FILE}.tmp.XXXXXX"'), 'SA-M21: deploy.sh nutzt mktemp statt .tmp.$$');
        $grantsCli = (string) file_get_contents($this->rootDir . '/cli/generate_db_grants.php');
        $this->assertTrue(str_contains($grantsCli, 'is_link($output)') && str_contains($grantsCli, "'xb'"), 'SA-M21: generate_db_grants.php prüft Symlinks und schreibt atomar per xb+rename');
        $bmSrc = (string) file_get_contents($this->rootDir . '/app/Services/BareMetalSetupService.php');
        $this->assertTrue(str_contains($bmSrc, "'[configured]'"), 'SA-M21: BareMetalSetupService leakt keine APP_KEY-Fragmente in Installationsberichten');
    }

    private function testSaI03KpiControllerPropertyFix(): void
    {
        $kpiSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/KpiController.php');
        $this->assertTrue(str_contains($kpiSrc, '$kpis->totalResolvedTickets'), 'SA-I03: KpiController nutzt $kpis->totalResolvedTickets');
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
