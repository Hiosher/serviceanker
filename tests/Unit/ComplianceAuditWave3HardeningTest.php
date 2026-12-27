<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\Core\Translator;
use App\Enums\AiTask;
use App\Enums\SystemModule;
use App\Models\AiTaskConfiguration;
use App\Models\LlmConfiguration;
use App\Models\ServiceCenter;
use App\Repositories\AiTaskConfigurationRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\AiConfigurationService;
use App\Services\AppProcurementAiAssistantService;
use App\Services\AuditLoggerService;
use App\Services\Llm\OllamaClient;
use App\Services\ModuleManagementService;
use App\Services\SystemHealthService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Regressions-Testsuite für Compliance-Audit Welle 3:
 * - GUI-02: Keine undefinierten CSS-Variablen & WCAG-2.1-AA-Dark-Mode-Kontrast (IRM-Phasen)
 * - GUI-04 / GUI-03 / GUI-11: Informelle Du-Tonalität, Middleware-/Service-i18n (DE/EN) & Glossar
 * - GUI-05 / GUI-09: Keine .proc-toolbar-/Legacy-Admin-Toolbars, keine HTML-Pfeile, Change-Edit-Aktionen
 * - GUI-06 / GUI-10: JS-URL-Sanitizing (topbar.js, smart_search.js), docs.js ohne Hex/cssText, Vuln-i18n
 * - AI-10: PROCUREMENT_DOC_ANALYSIS Task-Toggle in AppProcurementAiAssistantService::isAiAnalysisAvailable()
 * - ARCH-12 / ARCH-13 / ARCH-15 / ARCH-16 / ARCH-17 / SEC-15: strict_types, API-Envelopes, Superglobals,
 *   Clock/UTC, Cron-/Routen-Modulguards, cli/migrate.php ProcessLock & /api/broadcasts/active Idle-Ausschluss
 */
final class ComplianceAuditWave3HardeningTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testCssTokensAndDarkModeContrast();
        $this->testJsUrlSanitizingDocsAndNoArrowEntities();
        $this->testAi10ProcurementDocAnalysisTaskToggle();
        $this->testArchitectureStrictTypesSuperglobalsClockAndLocks();
        $this->testModuleGuardsAndApiEnvelopes();
        $this->testLocalizedMiddlewareAndGlossaryCleanups();

        echo "[OK] ComplianceAuditWave3HardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testCssTokensAndDarkModeContrast(): void
    {
        $mainCss = (string) file_get_contents($this->rootDir . '/public/assets/css/main.css');
        $compCss = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');

        $cleanAll = (string) preg_replace('/\/\*.*?\*\//s', '', $mainCss . "\n" . $compCss);
        $cleanAll = (string) preg_replace('/url\([^)]*\)|"[^"]*"|\'[^\']*\'/', '', $cleanAll);

        preg_match_all('/(--[a-zA-Z0-9_-]+)\s*:/', $cleanAll, $defs);
        $defined = array_flip($defs[1] ?? []);

        preg_match_all('/var\(\s*(--[a-zA-Z0-9_-]+)\s*\)/', $cleanAll, $uses);
        foreach (array_unique($uses[1] ?? []) as $varName) {
            $this->assertTrue(isset($defined[$varName]), "GUI-02: CSS-Variable '{$varName}' ohne Fallback ist definiert");
        }

        $this->assertTrue(
            str_contains($compCss, ".irm-phase-step-active .irm-phase-step-num {\n    background: var(--primary);\n    border-color: var(--primary);\n    color: var(--text-on-primary);"),
            'GUI-02: .irm-phase-step-active nutzt kontraststarkes var(--text-on-primary)'
        );
        $this->assertTrue(
            str_contains($compCss, ".irm-phase-step-done .irm-phase-step-num {\n    background: var(--success);\n    border-color: var(--success);\n    color: var(--text-on-primary);"),
            'GUI-02: .irm-phase-step-done nutzt kontraststarkes var(--text-on-primary)'
        );
        $this->assertTrue(!str_contains($compCss, '.proc-toolbar'), 'GUI-05: .proc-toolbar wurde aus components.css entfernt');
        $this->assertTrue(!str_contains($compCss, '.adm-ldap-toolbar'), 'GUI-09: .adm-ldap-toolbar wurde aus components.css entfernt');
        $this->assertTrue(!str_contains($compCss, '.adm-usr-toolbar'), 'GUI-09: .adm-usr-toolbar wurde aus components.css entfernt');
    }

    private function testJsUrlSanitizingDocsAndNoArrowEntities(): void
    {
        $topbarJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/topbar.js');
        $this->assertTrue(str_contains($topbarJs, 'function sanitizeClientUrl('), 'GUI-06: topbar.js definiert sanitizeClientUrl()');
        $this->assertTrue(str_contains($topbarJs, 'sanitizeClientUrl(item.url)'), 'GUI-06: topbar.js prüft Spotlight-URLs via sanitizeClientUrl()');
        $this->assertTrue(str_contains($topbarJs, 'sanitizeClientUrl(link.url)'), 'GUI-06: topbar.js prüft Quick-Link-URLs via sanitizeClientUrl()');
        $this->assertTrue(str_contains($topbarJs, '/^\/%5c/i'), 'GUI-06: topbar.js blockiert /%5c-Bypass');

        $smartJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/smart_search.js');
        $this->assertTrue(str_contains($smartJs, '/^\/%5c/i'), 'GUI-06: smart_search.js blockiert /%5c-Bypass');
        $this->assertTrue(!preg_match('/&(?:r|l|u|d)arr;/', $smartJs), 'GUI-09: smart_search.js enthält keine HTML-Pfeil-Entitäten');

        $docsJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/docs.js');
        $this->assertTrue(!str_contains($docsJs, '#f8fafc'), 'GUI-10: docs.js enthält keinen direkten Hex-Farbwert #f8fafc');
        $this->assertTrue(!str_contains($docsJs, 'cssText'), 'GUI-10: docs.js nutzt CSS-Klassen statt style.cssText');
        $this->assertTrue(str_contains($docsJs, "escapeHtml(t('docs.copy'))"), 'GUI-10: docs.js escaped t()-Übersetzungen vor innerHTML');

        $changeEditView = (string) file_get_contents($this->rootDir . '/views/changes/edit.php');
        $this->assertTrue(str_contains($changeEditView, 'class="form-actions-end mt-md"'), 'GUI-09: views/changes/edit.php richtet Aktionen rechtsbündig via .form-actions-end aus');
        $cancelPos = strpos($changeEditView, 'changes.create.btn_cancel');
        $submitPos = strpos($changeEditView, 'changes.edit.btn_save_and_submit');
        $this->assertTrue($cancelPos !== false && $submitPos !== false && $cancelPos < $submitPos, 'GUI-09: Abbrechen steht vor dem primären Absenden-Button');
    }

    private function testAi10ProcurementDocAnalysisTaskToggle(): void
    {
        $pdo = new class extends PDO {
            public function __construct() {}
        };
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable('2026-12-27 10:00:00', new DateTimeZone('UTC')); }
        };

        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'it', codePrefix: 'IT', name: 'IT', aiEnabled: true);
            }
        };
        $llmRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow(['id' => 1, 'is_enabled' => 1, 'provider' => 'ollama', 'api_url' => 'http://localhost:11434', 'model_name' => 'llama3.2']);
            }
        };
        $taskDisabledRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $task): ?AiTaskConfiguration {
                return AiTaskConfiguration::fromDatabaseRow([
                    'id' => 1, 'task_key' => $task->value, 'is_enabled' => $task === AiTask::PROCUREMENT_DOC_ANALYSIS ? 0 : 1,
                    'provider' => 'ollama', 'model_name' => 'llama3.2', 'temperature' => 0.2, 'max_tokens' => 300, 'timeout_seconds' => 3, 'system_prompt' => 'Test',
                ]);
            }
        };
        $taskEnabledRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $task): ?AiTaskConfiguration {
                return AiTaskConfiguration::fromDatabaseRow([
                    'id' => 1, 'task_key' => $task->value, 'is_enabled' => 1,
                    'provider' => 'ollama', 'model_name' => 'llama3.2', 'temperature' => 0.2, 'max_tokens' => 300, 'timeout_seconds' => 3, 'system_prompt' => 'Test',
                ]);
            }
        };
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
        }, $clock);
        $llmClient = new OllamaClient(static fn(): array => ['code' => 200, 'body' => '{}', 'error' => null]);
        $modEnabled = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $cfgOff = new AiConfigurationService($pdo, $taskDisabledRepo, $llmRepo, $llmClient, $auditLogger, $modEnabled, $clock);
        $procOff = new AppProcurementAiAssistantService($pdo, $cfgOff, null, $scRepo, $llmClient);
        $this->assertSame(false, $procOff->isAiAnalysisAvailable(1), 'AI-10: Deaktivierter Task PROCUREMENT_DOC_ANALYSIS blendet Beschaffungs-KI aus');

        $cfgOn = new AiConfigurationService($pdo, $taskEnabledRepo, $llmRepo, $llmClient, $auditLogger, $modEnabled, $clock);
        $procOn = new AppProcurementAiAssistantService($pdo, $cfgOn, null, $scRepo, $llmClient);
        $this->assertSame(true, $procOn->isAiAnalysisAvailable(1), 'AI-10: Aktiver Task PROCUREMENT_DOC_ANALYSIS erlaubt Beschaffungs-KI');
    }

    private function testArchitectureStrictTypesSuperglobalsClockAndLocks(): void
    {
        $healthSvc = new SystemHealthService(null, $this->rootDir, 'local', false);
        $report = $healthSvc->getSystemHealth('Nginx/1.26-Test');
        $this->assertSame('Nginx/1.26-Test', $report['webserver'], 'ARCH-15: SystemHealthService::getSystemHealth() nutzt injizierten Webserver-Parameter statt $_SERVER');

        foreach ([
            'app/Services/CiBaselineService.php',
            'app/Services/ExternalCmdbConflictService.php',
            'app/Services/ExternalCmdbSyncService.php',
            'app/Services/MailAccountService.php',
            'app/Services/DatabaseMigrationService.php',
        ] as $svcRel) {
            $src = (string) file_get_contents($this->rootDir . '/' . $svcRel);
            $this->assertTrue(!preg_match('/(?<![a-zA-Z0-9_>])date\s*\(/', $src), "ARCH-16: {$svcRel} nutzt kein lokales date() mehr");
        }

        $migrateSrc = (string) file_get_contents($this->rootDir . '/cli/migrate.php');
        $this->assertTrue(str_contains($migrateSrc, "ProcessLock::acquire('cli_migrate'"), 'ARCH-17: cli/migrate.php erwirbt ProcessLock gegen parallele Container-Starts');

        $authMwSrc = (string) file_get_contents($this->rootDir . '/app/Middleware/AuthMiddleware.php');
        $this->assertTrue(str_contains($authMwSrc, "'/api/broadcasts/active'"), 'SEC-15: AuthMiddleware schließt /api/broadcasts/active vom Idle-Timeout-Reset aus');
    }

    private function testModuleGuardsAndApiEnvelopes(): void
    {
        foreach ([
            'cli/cron_sla_check.php'             => 'SystemModule::TICKETING',
            'cli/cron_procurement_sla_check.php' => 'SystemModule::APP_PROCUREMENT',
            'cli/cron_irm_provision.php'         => 'SystemModule::IRM',
        ] as $cliRel => $expectedEnum) {
            $src = (string) file_get_contents($this->rootDir . '/' . $cliRel);
            $this->assertTrue(str_contains($src, "isEnabled({$expectedEnum})"), "ARCH-17: {$cliRel} prüft {$expectedEnum}");
        }

        $routesSrc = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assertTrue(str_contains($routesSrc, "'/api/v1/cmdb/ingest', [CmdbDiscoveryApiController::class, 'ingest'], ['module:cmdb']"), 'ARCH-17: /api/v1/cmdb/ingest nutzt module:cmdb');
        $this->assertTrue(str_contains($routesSrc, "'/api/cmdb/external/webhook', [ExternalCmdbApiController::class, 'webhook'], ['module:cmdb']"), 'ARCH-17: /api/cmdb/external/webhook nutzt module:cmdb');
        $this->assertTrue(str_contains($routesSrc, "'/feedback/{token}', [FeedbackController::class, 'show'], ['module:reporting_csat']"), 'ARCH-17: /feedback/{token} nutzt module:reporting_csat');
        $this->assertTrue(str_contains($routesSrc, "'/api/app-procurement/ai/prefill-intake'") && str_contains($routesSrc, "'module:app_procurement', 'module:ai_assistant'"), 'ARCH-17: Procurement-AI-Routen prüfen module:ai_assistant');

        $vulnApiSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/VulnerabilityApiController.php');
        $this->assertTrue(!str_contains($vulnApiSrc, "'Vulnerability management module is disabled.'"), 'GUI-10/ARCH-13: VulnerabilityApiController nutzt i18n & Response::jsonError(..., 503)');
        $this->assertTrue(str_contains($vulnApiSrc, "Response::jsonError(Translator::trans('vulnerabilities.admin.api_cmdb_module_disabled'), 503)"), 'GUI-10/ARCH-13: VulnerabilityApiController nutzt Response::jsonError für CMDB-503');
    }

    private function testLocalizedMiddlewareAndGlossaryCleanups(): void
    {
        $prevLocale = LocaleContext::current();
        try {
            LocaleContext::set('en');
            $this->assertSame(
                'Please change your password before accessing other areas.',
                Translator::trans('auth.middleware.must_change_password_flash'),
                'GUI-03: AuthMiddleware-Meldung ist auf Englisch lokalisiert'
            );
            $this->assertSame(
                'The quick link name must not be empty.',
                Translator::trans('common.quick_links.name_required'),
                'GUI-03: UserQuickLinkService-Validierung ist auf Englisch lokalisiert'
            );

            LocaleContext::set('de');
            $this->assertSame(
                'Startseite – ServiceAnker',
                Translator::trans('portal.page_titles.dashboard'),
                'GUI-11: Deutsches Glossar nutzt Startseite statt Dashboard im Seitentitel'
            );
            $this->assertSame(
                'Statusseite & Meldungen',
                Translator::trans('navigation.items.status_maintenance'),
                'GUI-11: Deutsches Glossar nutzt Statusseite statt Status-Page'
            );
            $this->assertTrue(
                str_contains(Translator::trans('tickets.messages.request_created', ['number' => 'SR#1']), 'Service-Anfrage (Service Request)'),
                'GUI-11: Deutsches Glossar nutzt Service-Anfrage (Service Request)'
            );
        } finally {
            LocaleContext::set($prevLocale);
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
    (new ComplianceAuditWave3HardeningTest())->runAll();
}
