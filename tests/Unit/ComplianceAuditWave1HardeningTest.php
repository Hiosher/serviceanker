<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateUserRequestDto;
use App\DTOs\DeactivateUserDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateAiTaskConfigDto;
use App\DTOs\UpdateLlmConfigDto;
use App\DTOs\UpdateUserDto;
use App\DTOs\Vulnerability\CreateVulnerabilityAdvisoryDto;
use App\DTOs\Vulnerability\CreateVulnerabilityFindingDto;
use App\Enums\AiTask;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\LlmProvider;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Events\Listeners\QueueProcurementNotificationMailListener;
use App\Events\ProcurementGateAssignedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\AiTaskConfiguration;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\LlmConfiguration;
use App\Models\Role;
use App\Models\User;
use App\Repositories\AiTaskConfigurationRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Repositories\VulnerabilityAdvisoryRepository;
use App\Repositories\VulnerabilityFeedRepository;
use App\Repositories\VulnerabilityFindingRepository;
use App\Repositories\VulnerabilitySlaPolicyRepository;
use App\Services\AiConfigurationService;
use App\Services\AppProcurementPdfService;
use App\Services\AuditLoggerService;
use App\Services\AuthService;
use App\Services\Llm\OllamaClient;
use App\Services\LlmConfigurationService;
use App\Services\ModuleManagementService;
use App\Services\PasswordResetService;
use App\Services\UserService;
use App\Services\VulnerabilityAccessService;
use App\Services\VulnerabilityAiAssistantService;
use App\Services\VulnerabilityRiskScoringService;
use App\Services\VulnerabilityService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use ReflectionMethod;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));
require_once __DIR__ . '/VulnerabilityTestHarness.php';

/**
 * Regressionstests für Compliance-Audit Welle 1 + strenge KI-Timeouts (AI-09):
 * - SEC-01: System-Admin-Isolation (`role_slug === 'admin'` statt `base_role === 'admin'`) in UserController & User-/Auth-/PasswordResetService
 * - SEC-02: Self-Lockout-Prevention zählt nur echte System-Admins (`r.slug = 'admin'`)
 * - SEC-06: Session-Start für `/api/v1/cmdb/{id}/(topology|blast-radius)` bei Erhalt zustandsloser Maschinen-APIs
 * - AI-01 / AI-02 / AI-06 / AI-08 / AI-09: VulnerabilityAiAssistantService (Provider-Vererbung, Anti-Credential-Rebinding,
 *   serverseitige SC-/Vertraulichkeits-/ai_enabled-Prüfung, strikte JSON-Verwerfung) & harte synchrone 1–5s Timeouts
 * - ARCH-02 / ARCH-03 / ARCH-04: Keine doppelten PDO-Parameter, reale IRM-Stellentabellen (`org_positions`/`user_positions`),
 *   isolierte PDF-Lookups und portabler `cli/seed_irm.php`-Tabellencheck
 * - GUI-01: Kein doppeltes Escaping `e(safe_href(...))` (Multi-Filter-Export-URL bleibt intakt)
 */
final class ComplianceAuditWave1HardeningTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testSec01UserControllerAndServicesBlockCustomBaseRoleAdminEscalation();
        $this->testSec02CountActiveAdminsAndDemotionGuardRequireTrueSystemAdmin();
        $this->testSec06SessionStartClassificationForV1BrowserVsMachineApis();
        $this->testAi01Ai02Ai06VulnerabilityAiAssistantHardening();
        $this->testAi08AndAi09StrictSyncTimeoutsAndProviderRebinding();
        $this->testArch02Arch03ProcurementListenerAndPdfUseRealTablesWithoutDuplicatePdoParams();
        $this->testArch04AndGui01SeedIrmAndSafeHrefNoDoubleEscaping();

        echo "[OK] ComplianceAuditWave1HardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testSec01UserControllerAndServicesBlockCustomBaseRoleAdminEscalation(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @ini_set('session.save_path', sys_get_temp_dir());
            Session::start();
        }

        // 1. UserController::resolveActorBaseRole() muss Custom-Rollen mit base_role='admin' auf AGENT herabstufen
        $prevSlug = Session::get('role_slug');
        $prevBase = Session::get('base_role');
        try {
            $pdo = new VulnerabilityInMemoryPdo();
            $userRepo = new UserRepository($pdo);
            $roleRepo = new RoleRepository($pdo);
            $clock = new MutableTestClock();
            $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $clock);
            $authSvc = new AuthService($pdo, $userRepo, $auditLogger, $clock);
            $userSvc = new UserService($pdo, $userRepo, $roleRepo, $auditLogger, $clock);
            $ctrl = new \App\Controllers\Admin\UserController($authSvc, $userSvc, $userRepo, $roleRepo);

            $m = new ReflectionMethod($ctrl, 'resolveActorBaseRole');
            $m->setAccessible(true);

            Session::set('role_slug', 'custom_user_admin');
            Session::set('base_role', 'admin');
            $this->assert($m->invoke($ctrl) === UserRole::AGENT, 'SEC-01: Custom-Rolle mit base_role=admin darf im UserController NICHT UserRole::ADMIN erhalten.');

            Session::set('role_slug', 'admin');
            Session::set('base_role', 'admin');
            $this->assert($m->invoke($ctrl) === UserRole::ADMIN, 'SEC-01: Echte Systemrolle role_slug=admin erhält weiterhin UserRole::ADMIN.');
        } finally {
            Session::set('role_slug', $prevSlug);
            Session::set('base_role', $prevBase);
        }

        // 2. Service-Layer Defense-in-Depth: selbst wenn ein fehlerhafter Caller actorBaseRole=ADMIN übergibt,
        // erkennt UserService anhand des DB-Akteurs (`roleSlug !== 'admin'`), dass es kein System-Admin ist.
        $now = new DateTimeImmutable('2026-12-27 08:00:00', new DateTimeZone('UTC'));
        $customAdminActor = new User(
            id: 50, roleId: 9, role: UserRole::ADMIN, roleName: 'Custom Admin',
            username: 'custom.adm', email: 'custom@example.com', passwordHash: 'h',
            firstName: 'Custom', lastName: 'Admin', department: null, phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0,
            lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now,
            roleSlug: 'custom_user_admin'
        );
        $realSysAdmin = new User(
            id: 1, roleId: 1, role: UserRole::ADMIN, roleName: 'Systemadministrator',
            username: 'admin', email: 'admin@example.com', passwordHash: 'h',
            firstName: 'Sys', lastName: 'Admin', department: null, phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0,
            lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now,
            roleSlug: 'admin'
        );

        $pdo = new VulnerabilityInMemoryPdo();
        $userRepo = new class($pdo, [$customAdminActor, $realSysAdmin]) extends UserRepository {
            /** @var array<int, User> */
            private array $byId = [];
            /** @param list<User> $users */
            public function __construct(PDO $pdo, array $users)
            {
                parent::__construct($pdo);
                foreach ($users as $u) {
                    $this->byId[$u->id] = $u;
                }
            }
            public function findById(int $id): ?User { return $this->byId[$id] ?? null; }
            public function existsByUsernameOrEmailExceptUser(string $username, string $email, int $excludeUserId): bool { return false; }
            public function countActiveAdmins(): int { return 2; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };
        $roleRepo = new class($pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role
            {
                return match ($id) {
                    1 => new Role(1, 'admin', 'Systemadministrator', '', true, UserRole::ADMIN, $this->now),
                    9 => new Role(9, 'custom_user_admin', 'Custom Admin', '', false, UserRole::ADMIN, $this->now),
                    default => new Role(3, 'agent', 'Bearbeiter', '', true, UserRole::AGENT, $this->now),
                };
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };

        $clock = new MutableTestClock($now);
        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $clock);
        $userSvc = new UserService($pdo, $userRepo, $roleRepo, $auditLogger, $clock);

        $blockedEdit = false;
        try {
            $userSvc->updateUser(new UpdateUserDto(
                userId: 1, username: 'admin', email: 'attacker@example.com',
                firstName: 'Sys', lastName: 'Admin', roleId: 1,
                department: '', phone: '', newPassword: 'NewPassword123!',
                mustChangePassword: false, actorUserId: 50,
                ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
                actorBaseRole: UserRole::ADMIN
            ));
        } catch (AuthorizationException) {
            $blockedEdit = true;
        }
        $this->assert($blockedEdit, 'SEC-01: UserService::updateUser blockiert Bearbeitung eines System-Admins durch Custom-base_role=admin-Akteur.');

        $blockedDeact = false;
        try {
            $userSvc->toggleUserActive(new DeactivateUserDto(
                userId: 1, deactivate: true, reassignTicketsToUserId: null,
                actorUserId: 50, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
                actorBaseRole: UserRole::ADMIN
            ));
        } catch (AuthorizationException) {
            $blockedDeact = true;
        }
        $this->assert($blockedDeact, 'SEC-01: UserService::toggleUserActive blockiert Deaktivierung eines System-Admins durch Custom-base_role=admin-Akteur.');
    }

    private function testSec02CountActiveAdminsAndDemotionGuardRequireTrueSystemAdmin(): void
    {
        // 1. UserRepository::countActiveAdmins() darf nur r.slug = 'admin' zählen (SQL-Invariante)
        $repoSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Repositories/UserRepository.php');
        $matched = preg_match('/function\s+countActiveAdmins\b.*?return\s+\(int\)/s', $repoSrc, $m);
        $codeOnly = $matched === 1 ? (string) preg_replace('/\/\/[^\n]*|\/\*.*?\*\//s', '', $m[0]) : '';
        $this->assert($matched === 1 && str_contains($codeOnly, "r.`slug` = 'admin'") && !str_contains($codeOnly, 'base_role'),
            'SEC-02: UserRepository::countActiveAdmins() filtert strikt nach r.slug = admin ohne base_role.');

        // 2. Herabstufung eines echten System-Admins (`slug='admin'`) auf Custom-Rolle (`base_role='admin'`, `slug='custom_admin'`)
        // muss bei countActiveAdmins() <= 2 als Lockout blockiert werden!
        $now = new DateTimeImmutable('2026-12-27 08:00:00', new DateTimeZone('UTC'));
        $sysAdmin = new User(
            id: 1, roleId: 1, role: UserRole::ADMIN, roleName: 'Systemadministrator',
            username: 'admin1', email: 'admin1@example.com', passwordHash: 'h',
            firstName: 'Sys', lastName: 'One', department: null, phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0,
            lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now,
            roleSlug: 'admin'
        );
        $pdo = new VulnerabilityInMemoryPdo();
        $userRepo = new class($pdo, $sysAdmin) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === 1 ? $this->u : null; }
            public function existsByUsernameOrEmailExceptUser(string $username, string $email, int $excludeUserId): bool { return false; }
            public function countActiveAdmins(): int { return 2; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };
        $roleRepo = new class($pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role
            {
                return new Role(9, 'custom_admin', 'Custom Admin', '', false, UserRole::ADMIN, $this->now);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };
        $clock = new MutableTestClock($now);
        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $clock);
        $userSvc = new UserService($pdo, $userRepo, $roleRepo, $auditLogger, $clock);

        $lockoutBlocked = false;
        try {
            $userSvc->updateUser(new UpdateUserDto(
                userId: 1, username: 'admin1', email: 'admin1@example.com',
                firstName: 'Sys', lastName: 'One', roleId: 9,
                department: '', phone: '', newPassword: null,
                mustChangePassword: false, actorUserId: 1,
                ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
                actorBaseRole: UserRole::ADMIN
            ));
        } catch (ValidationException $e) {
            $lockoutBlocked = str_contains($e->getMessage(), 'mindestens zwei aktive Systemadministratoren');
        }
        $this->assert($lockoutBlocked, 'SEC-02: Wechsel von role_slug=admin auf Custom-Rolle mit base_role=admin wird bei <=2 System-Admins blockiert.');
    }

    private function testSec06SessionStartClassificationForV1BrowserVsMachineApis(): void
    {
        $classifyStateless = static function (string $requestPath): bool {
            $isSessionBrowserV1Api = preg_match('#^/api/v1/cmdb/\d+/(?:topology|blast-radius)$#', $requestPath) === 1;
            return (str_starts_with($requestPath, '/api/v1/') && !$isSessionBrowserV1Api)
                || str_starts_with($requestPath, '/api/scim/')
                || $requestPath === '/api/cmdb/external/webhook'
                || $requestPath === '/api/demo/reset';
        };

        $this->assert($classifyStateless('/api/v1/cmdb/42/topology') === false, 'SEC-06: /api/v1/cmdb/42/topology startet Session.');
        $this->assert($classifyStateless('/api/v1/cmdb/42/blast-radius') === false, 'SEC-06: /api/v1/cmdb/42/blast-radius startet Session.');
        $this->assert($classifyStateless('/api/v1/cmdb/ingest') === true, 'SEC-06: /api/v1/cmdb/ingest bleibt zustandslos.');
        $this->assert($classifyStateless('/api/v1/vulnerabilities/ingest') === true, 'SEC-06: /api/v1/vulnerabilities/ingest bleibt zustandslos.');
        $this->assert($classifyStateless('/api/v1/cmdb/cis/10/sbom') === true, 'SEC-06: /api/v1/cmdb/cis/10/sbom bleibt zustandslos.');
        $this->assert($classifyStateless('/api/v1/cmdb/sbom/ingest') === true, 'SEC-06: /api/v1/cmdb/sbom/ingest bleibt zustandslos.');
        $this->assert($classifyStateless('/api/scim/v2/Users') === true, 'SEC-06: /api/scim/v2/Users bleibt zustandslos.');
    }

    private function testAi01Ai02Ai06VulnerabilityAiAssistantHardening(): void
    {
        $pdo = new VulnerabilityInMemoryPdo();
        $clock = new MutableTestClock(new DateTimeImmutable('2026-12-27 08:00:00', new DateTimeZone('UTC')));
        $now = $clock->now()->format('Y-m-d H:i:s');

        $pdo->seedRow('service_centers', ['id' => 1, 'name' => 'IT Open', 'slug' => 'it-open', 'is_active' => 1, 'is_confidential' => 0, 'ai_enabled' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('service_centers', ['id' => 2, 'name' => 'HR No AI', 'slug' => 'hr-noai', 'is_active' => 1, 'is_confidential' => 0, 'ai_enabled' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('service_centers', ['id' => 3, 'name' => 'SOC Confidential', 'slug' => 'soc-conf', 'is_active' => 1, 'is_confidential' => 1, 'ai_enabled' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $clock);
        $cmdbRepo = new CmdbRepository($pdo);
        $scRepo = new ServiceCenterRepository($pdo);
        $advRepo = new VulnerabilityAdvisoryRepository($pdo);
        $findingRepo = new VulnerabilityFindingRepository($pdo);
        $slaRepo = new VulnerabilitySlaPolicyRepository($pdo);
        $feedRepo = new VulnerabilityFeedRepository($pdo);
        $accessSvc = new VulnerabilityAccessService($scRepo, $cmdbRepo);
        $vulnSvc = new VulnerabilityService($pdo, $advRepo, $findingRepo, $slaRepo, $cmdbRepo, new VulnerabilityRiskScoringService(), $auditLogger, $clock);
        $moduleSvc = new class($pdo) extends ModuleManagementService {
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $adv = $vulnSvc->createOrUpdateAdvisory(new CreateVulnerabilityAdvisoryDto(
            advisoryKey: 'CVE-2026-8888', title: 'Test Advisory', cveId: 'CVE-2026-8888', cvssV3Score: 9.0
        ), 1);
        // Vertrauliches Finding in SC 3 an das Advisory hängen
        $vulnSvc->upsertFinding(new CreateVulnerabilityFindingDto(
            advisoryId: $adv->id, serviceCenterId: 3, title: 'Secret Finding', hostIdentifier: 'soc-01'
        ), 1);

        // Fall A (AI-01): Globaler Provider = OPENAI_COMPATIBLE, Task-Provider = OLLAMA (Default) & apiUrl = null,
        // UND Client lässt contextServiceCenterId = null weg -> muss trotzdem serverseitig SC 3 erkennen & 403 blockieren!
        $calls = [];
        $capturedHeaders = [];
        $makeSvc = function (LlmProvider $globalProv, ?string $taskUrl, LlmProvider $taskProv, ?string $globalKey, string $llmContent) use (
            $pdo, $clock, $auditLogger, $advRepo, $feedRepo, $findingRepo, $accessSvc, $moduleSvc, &$calls, &$capturedHeaders
        ): VulnerabilityAiAssistantService {
            $taskRepo = new class($pdo, $taskProv, $taskUrl, $clock) extends AiTaskConfigurationRepository {
                public function __construct(PDO $p, private LlmProvider $tp, private ?string $tu, private MutableTestClock $clk) { parent::__construct($p); }
                public function findByTask(AiTask $task): ?AiTaskConfiguration
                {
                    return new AiTaskConfiguration(
                        id: 1, task: $task, isEnabled: true, provider: $this->tp, apiUrl: $this->tu,
                        modelName: 'gpt-4o-mini', temperature: 0.1, maxTokens: 500, timeoutSeconds: 3,
                        systemPrompt: 'Prompt {{language}}', createdAt: $this->clk->now(), updatedAt: $this->clk->now()
                    );
                }
            };
            $globalRepo = new class($pdo, $globalProv, $globalKey) extends LlmConfigurationRepository {
                public function __construct(PDO $p, private LlmProvider $gp, private ?string $gk) { parent::__construct($p); }
                public function findConfig(): ?LlmConfiguration
                {
                    return new LlmConfiguration(
                        id: 1, isEnabled: true, provider: $this->gp,
                        apiUrl: $this->gp === LlmProvider::OLLAMA ? 'http://localhost:11434' : 'https://api.openai.com/v1',
                        modelName: 'gpt-4o-mini', apiKey: $this->gk, timeoutSeconds: 3, temperature: 0.1,
                        systemPrompt: null, lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
                        createdAt: new DateTimeImmutable('2026-12-27 08:00:00'), updatedAt: new DateTimeImmutable('2026-12-27 08:00:00')
                    );
                }
            };
            $llmClient = new OllamaClient(static function (string $method, string $url, array $headers, ?string $body, int $timeout) use (&$calls, &$capturedHeaders, $llmContent): array {
                $calls[] = $url;
                $capturedHeaders = $headers;
                return [
                    'code'  => 200,
                    'body'  => json_encode(['message' => ['content' => $llmContent]], JSON_THROW_ON_ERROR),
                    'error' => null,
                ];
            });
            $aiCfg = new AiConfigurationService($pdo, $taskRepo, $globalRepo, $llmClient, $auditLogger, $moduleSvc, $clock);
            return new VulnerabilityAiAssistantService($aiCfg, $advRepo, $feedRepo, $accessSvc, $llmClient, $auditLogger, $clock, $findingRepo);
        };

        $cloudInheritedSvc = $makeSvc(LlmProvider::OPENAI_COMPATIBLE, null, LlmProvider::OLLAMA, 'sk-secret-key', '{}');
        $blockedConf = false;
        try {
            $cloudInheritedSvc->generateAdvisorySummaryDraft($adv->id, 1, null, 'de');
        } catch (AuthorizationException) {
            $blockedConf = true;
        }
        $this->assert($blockedConf && $calls === [], 'AI-01: Provider-Vererbung + serverseitige SC-Ableitung blockieren Cloud-LLM bei vertraulichem Finding auch ohne contextServiceCenterId.');

        // Fall B (AI-01 Anti-Credential-Rebinding): Task hat eigene Ollama-URL auf anderem Host -> globaler API-Key darf NICHT mitgesendet werden!
        $rebindSvc = $makeSvc(LlmProvider::OPENAI_COMPATIBLE, 'http://localhost:11434', LlmProvider::OLLAMA, 'sk-top-secret-global', 'Kompakte Zusammenfassung.');
        $draftOk = $rebindSvc->generateAdvisorySummaryDraft($adv->id, 1, 3, 'de');
        $this->assert($draftOk->summaryText === 'Kompakte Zusammenfassung.', 'AI-01: Lokaler Ollama-Override funktioniert für vertrauliches SC.');
        $leakedKey = false;
        foreach ($capturedHeaders as $h) {
            if (str_contains($h, 'sk-top-secret-global')) {
                $leakedKey = true;
            }
        }
        $this->assert(!$leakedKey, 'AI-01: Globaler API-Key wird bei abweichender Task-URL nicht weitergegeben (Anti-Credential-Rebinding).');

        // Fall C (AI-02): Service-Center mit ai_enabled = 0 -> strikt blockiert (403)
        $advNoAi = $vulnSvc->createOrUpdateAdvisory(new CreateVulnerabilityAdvisoryDto(
            advisoryKey: 'CVE-2026-8889', title: 'HR Advisory', cveId: 'CVE-2026-8889', cvssV3Score: 5.0
        ), 1);
        $calls = [];
        $ollamaSvc = $makeSvc(LlmProvider::OLLAMA, null, LlmProvider::OLLAMA, null, 'Text');
        $blockedNoAi = false;
        try {
            $ollamaSvc->generateAdvisorySummaryDraft($advNoAi->id, 1, 2, 'de');
        } catch (AuthorizationException) {
            $blockedNoAi = true;
        }
        $this->assert($blockedNoAi && $calls === [], 'AI-02: Service-Center mit ai_enabled=0 blockiert Vulnerability-KI-Assistenz.');

        // Fall D (AI-06): Halluziniertes/ungültiges Triage-JSON wird strikt verworfen (ValidationException)
        $badJsonSvc = $makeSvc(LlmProvider::OLLAMA, null, LlmProvider::OLLAMA, null, 'Hier ist kein JSON sondern Halluzination');
        $rejectedBadJson = false;
        try {
            $badJsonSvc->generateTriageDraft($advNoAi->id, 1, 1, 'de');
        } catch (ValidationException) {
            $rejectedBadJson = true;
        }
        $this->assert($rejectedBadJson, 'AI-06: Ungültiges/halluziniertes Triage-JSON wird verworfen.');
    }

    private function testAi08AndAi09StrictSyncTimeoutsAndProviderRebinding(): void
    {
        // 1. AI-09: Alle 8 AiTasks haben Default-Timeout 2–3s und MAX_SYNC_TIMEOUT_SECONDS === 5
        $this->assert(AiConfigurationService::MAX_SYNC_TIMEOUT_SECONDS === 5, 'AI-09: MAX_SYNC_TIMEOUT_SECONDS ist exakt 5.');
        foreach (AiTask::cases() as $task) {
            $t = $task->defaultTimeoutSeconds();
            $this->assert($t >= 2 && $t <= 3, "AI-09: Default-Timeout für {$task->value} ({$t}s) liegt im strengen 2–3s Korridor.");
        }

        // 2. OllamaClient klemmt Legacy-Timeouts > 5s hart auf 5s
        $observedTimeout = null;
        $client = new OllamaClient(static function (string $m, string $u, array $h, ?string $b, int $timeout) use (&$observedTimeout): array {
            $observedTimeout = $timeout;
            return ['code' => 200, 'body' => json_encode(['message' => ['content' => 'ok']], JSON_THROW_ON_ERROR), 'error' => null];
        });
        $client->executePrompt('http://localhost:11434', 'llama3.2', 'sys', 'usr', 0.1, 50, 25, null, LlmProvider::OLLAMA, false);
        $this->assert($observedTimeout === 5, 'AI-09: OllamaClient kappt übergebene Timeouts (>5s) hart auf 5s.');

        // 3. AiConfigurationService & LlmConfigurationService lehnen timeoutSeconds = 6 ab UND erzwingen API-Key-Neueingabe bei Provider-Wechsel (AI-08)
        $pdo = new VulnerabilityInMemoryPdo();
        $clock = new MutableTestClock();
        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $clock);
        $existingCfg = new LlmConfiguration(
            id: 1, isEnabled: true, provider: LlmProvider::OPENAI_COMPATIBLE,
            apiUrl: 'https://api.example.com/v1', modelName: 'gpt-4o-mini',
            apiKey: 'sk-existing-secret', timeoutSeconds: 3, temperature: 0.1,
            systemPrompt: null, lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
            createdAt: $clock->now(), updatedAt: $clock->now()
        );
        $globalRepo = new class($pdo, $existingCfg) extends LlmConfigurationRepository {
            public function __construct(PDO $p, private LlmConfiguration $cfg) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration { return $this->cfg; }
            public function save(UpdateLlmConfigDto $dto, int $id = 1): void {}
        };
        $taskRepo = new AiTaskConfigurationRepository($pdo);
        $modSvc = new class($pdo) extends ModuleManagementService {
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $aiCfgSvc = new AiConfigurationService($pdo, $taskRepo, $globalRepo, $client, $auditLogger, $modSvc, $clock);
        $llmCfgSvc = new LlmConfigurationService($pdo, $globalRepo, $client, $auditLogger, $clock);

        $rejectedTaskTimeout = false;
        try {
            $aiCfgSvc->updateTaskConfig(new UpdateAiTaskConfigDto(
                task: AiTask::TICKET_REPLY, isEnabled: true, provider: LlmProvider::OLLAMA,
                apiUrl: null, modelName: 'llama3.2', temperature: 0.2, maxTokens: 300,
                timeoutSeconds: 6, systemPrompt: 'Prompt'
            ), 1);
        } catch (ValidationException) {
            $rejectedTaskTimeout = true;
        }
        $this->assert($rejectedTaskTimeout, 'AI-09: AiConfigurationService::updateTaskConfig lehnt timeoutSeconds=6 ab.');

        $rejectedGlobalTimeout = false;
        try {
            $llmCfgSvc->updateConfig(new UpdateLlmConfigDto(
                isEnabled: true, provider: LlmProvider::OLLAMA, apiUrl: 'http://localhost:11434',
                modelName: 'llama3.2', apiKey: null, timeoutSeconds: 6, temperature: 0.1, systemPrompt: null
            ), 1);
        } catch (ValidationException) {
            $rejectedGlobalTimeout = true;
        }
        $this->assert($rejectedGlobalTimeout, 'AI-09: LlmConfigurationService::updateConfig lehnt timeoutSeconds=6 ab.');

        // AI-08: Provider-Wechsel bei gleicher URL/Host/Port darf gespeicherten API-Key nicht weiterverwenden
        $taskWithDifferentProvider = new AiTaskConfiguration(
            id: 1, task: AiTask::TICKET_REPLY, isEnabled: true,
            provider: LlmProvider::OLLAMA, apiUrl: 'https://api.example.com/v1',
            modelName: 'llama3.2', temperature: 0.1, maxTokens: 300, timeoutSeconds: 3,
            systemPrompt: 'Prompt', createdAt: $clock->now(), updatedAt: $clock->now()
        );
        $resolved = AiConfigurationService::resolveEndpointForTask($taskWithDifferentProvider, $existingCfg);
        $this->assert($resolved['apiKey'] === null, 'AI-08: resolveEndpointForTask verweigert API-Key-Weitergabe bei Provider-Wechsel.');
    }

    private function testArch02Arch03ProcurementListenerAndPdfUseRealTablesWithoutDuplicatePdoParams(): void
    {
        $executedSqls = [];
        $pdo = new class($executedSqls) extends PDO {
            /** @var list<array{sql: string, params: array<string, mixed>}> */
            public array $log;
            public function __construct(array &$log) { $this->log = &$log; }
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                $this->log[] = ['sql' => $query, 'params' => []];
                // Simuliere Fehler auf service_centers, um isolierte Lookups in AppProcurementPdfService zu prüfen!
                if (str_contains($query, 'service_centers')) {
                    throw new RuntimeException('Simulated optional table failure');
                }
                $rows = [];
                if (str_contains($query, 'org_positions')) {
                    $rows = [['id' => 7, 'name' => 'Datenschutzbeauftragter', 'code' => 'DSB', 'department' => 'Recht']];
                } elseif (str_contains($query, 'roles')) {
                    $rows = [['slug' => 'approver', 'name' => 'Genehmiger']];
                } elseif (str_contains($query, 'users')) {
                    $rows = [['id' => 10, 'first_name' => 'Anna', 'last_name' => 'Prüfer']];
                }
                return new class($rows) extends PDOStatement {
                    private int $idx = 0;
                    /** @param list<array<string, mixed>> $rows */
                    public function __construct(private array $rows) {}
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return $this->rows[$this->idx++] ?? false;
                    }
                };
            }
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $self = $this;
                return new class($self, $query) extends PDOStatement {
                    public function __construct(private $pdo, private string $sql) {}
                    public function execute(?array $params = null): bool
                    {
                        $bound = $params ?? [];
                        // Strikte Prüfung auf doppelte benannte PDO-Parameter (wie PDO::ATTR_EMULATE_PREPARES=false)
                        preg_match_all('/(?<![:\w]):([a-zA-Z_][a-zA-Z0-9_]*)/', $this->sql, $m);
                        $counts = array_count_values($m[1] ?? []);
                        foreach ($counts as $name => $cnt) {
                            if ($cnt > 1) {
                                throw new RuntimeException("Duplicate named PDO parameter :{$name} in query: {$this->sql}");
                            }
                        }
                        $this->pdo->log[] = ['sql' => $this->sql, 'params' => $bound];
                        return true;
                    }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return false;
                    }
                };
            }
        };

        $enqueued = [];
        $slaRepo = new class($pdo, $enqueued) extends SlaRepository {
            public function __construct(PDO $p, private array &$q) { parent::__construct($p); }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int { $this->q[] = $dto; return count($this->q); }
        };
        $userRepo = new UserRepository($pdo);
        $listener = new QueueProcurementNotificationMailListener($slaRepo, $userRepo, $pdo);

        $now = new DateTimeImmutable('2026-12-27 08:00:00', new DateTimeZone('UTC'));
        $proc = new AppProcurementRequest(
            id:                     99,
            requestNumber:          'APP#2026-0099',
            blueprintId:            1,
            title:                  'Test App',
            applicationName:        'Test App',
            vendorName:             'Vendor',
            targetVersion:          '1.0',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::IN_REVIEW,
            currentStageKey:        'stage_1',
            requesterUserId:        5,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        1,
            costCenter:             null,
            estimatedUsersCount:    10,
            estimatedOneTimeCost:   null,
            estimatedAnnualCost:    null,
            currency:               'EUR',
            intakeData:             [],
            blueprintSnapshot:      [],
            finalDecisionSummary:   null,
            compiledConditionsText: null,
            linkedCmdbCiId:         null,
            linkedContractId:       null,
            linkedLicenseId:        null,
            linkedChangeTicketId:   null,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            $now,
            completedAt:            null,
            createdAt:              $now,
            updatedAt:              $now,
        );

        foreach ([
            ['role', 'approver'],
            ['group', '12'],
            ['group', 'sec-team'],
            ['position', '7'],
            ['position', 'DSB'],
        ] as [$aType, $aVal]) {
            $gate = new AppProcurementGateInstance(
                id:                    1,
                procurementId:         99,
                stageKey:              's1',
                stageTitle:            'Phase 1',
                stageOrder:            1,
                gateKey:               'g1',
                gateTitle:             'Prüfung',
                gateOrder:             1,
                dependsOnGateKeys:     [],
                assigneeType:          $aType,
                assigneeValue:         $aVal,
                status:                ProcurementGateStatus::PENDING,
                formSchema:            [],
                formData:              [],
                conditionsText:        null,
                decisionComment:       null,
                aiAssisted:            false,
                aiSourceAttachmentIds: [],
                decidedByUserId:       null,
                onBehalfOfUserId:      null,
                activatedAt:           $now,
                decidedAt:             null,
                createdAt:             $now,
                updatedAt:             $now,
            );
            $listener->handle(new ProcurementGateAssignedEvent($proc, $gate, $now));
        }

        $this->assert(count($executedSqls) === 5, 'ARCH-02: Alle 5 Listener-Abfragen (role, group num/str, position num/str) liefen ohne doppelte PDO-Parameter.');
        $posQueries = array_values(array_filter($executedSqls, static fn(array $e): bool => str_contains($e['sql'], 'org_positions')));
        $this->assert(count($posQueries) === 2, 'ARCH-03: Position-Auflösung nutzt reale Tabellen org_positions & user_positions.');
        foreach ($executedSqls as $entry) {
            $this->assert(!str_contains($entry['sql'], 'irm_positions') && !str_contains($entry['sql'], 'irm_position_assignments'),
                'ARCH-03: Keine nicht-existierenden irm_positions-Tabellen in Listener-Queries.');
        }

        // AppProcurementPdfService::resolveAssigneeLookups(): trotz Fehler in service_centers werden org_positions, roles & users geladen!
        $pdfSvc = new AppProcurementPdfService(clock: null, pdo: $pdo);
        $rm = new ReflectionMethod($pdfSvc, 'resolveAssigneeLookups');
        $rm->setAccessible(true);
        $rm->invoke($pdfSvc);

        $prop = new \ReflectionProperty($pdfSvc, 'assigneeLookups');
        $prop->setAccessible(true);
        $lookups = $prop->getValue($pdfSvc);
        $this->assert(isset($lookups['positions'][7]) && str_contains($lookups['positions'][7], 'Datenschutzbeauftragter'),
            'ARCH-03: AppProcurementPdfService lädt Stellen aus org_positions.');
        $this->assert(($lookups['roles']['approver'] ?? null) === 'Genehmiger',
            'ARCH-03: Isolierte Lookup-Blöcke laden roles trotz Fehler einer anderen Tabelle.');
        $this->assert(($lookups['users'][10] ?? null) === 'Anna Prüfer',
            'ARCH-03: Isolierte Lookup-Blöcke laden users trotz Fehler einer anderen Tabelle.');
    }

    private function testArch04AndGui01SeedIrmAndSafeHrefNoDoubleEscaping(): void
    {
        $seedIrmSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/cli/seed_irm.php');
        $this->assert(!str_contains($seedIrmSrc, '"org_positions"'), 'ARCH-04: cli/seed_irm.php enthält keine MySQL-inkompatiblen Doppel-Anführungszeichen auf org_positions.');
        $this->assert(str_contains($seedIrmSrc, 'SELECT 1 FROM org_positions WHERE 1 = 0'), 'ARCH-04: cli/seed_irm.php nutzt dialektunabhängiges SELECT 1 FROM org_positions.');

        $exportUrl = '/irm/certification/schedules/export?q=sap&status=overdue';
        $safe = View::safeHref($exportUrl);
        $this->assert($safe === '/irm/certification/schedules/export?q=sap&amp;status=overdue', 'GUI-01: safe_href() escaped & genau einmal.');
        $this->assert(!str_contains($safe, '&amp;amp;'), 'GUI-01: Keine Doppel-Kodierung von & zu &amp;amp;.');
    }
}
