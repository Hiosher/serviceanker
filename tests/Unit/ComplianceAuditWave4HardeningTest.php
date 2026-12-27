<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Enums\SystemModule;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Regressions-Testsuite für Compliance-Audit Welle 4:
 * - DOC-01..DOC-05 / DOC-07 / DOC-08: Synchronität von ADR §13 (16 SystemModule), hardening.md (DENY / frame-ancestors 'none'),
 *   DE/EN 08_ai_assistant.md (8 AiTasks, reale Routen & Permissions), ADMIN_MANUAL ({{language}}), security_guidelines & docker-compose.yml
 * - SEC-15: 0750-Verzeichnisse, realpath()-Containment, Dockerfile SSL-Härtung & kein sed-APP_KEY, SVG Cache-Control, Redirect-Header, x5c-EC-Kurve
 * - AI-11 / AI-12: Explizites KI-Badge in smart_search.js, keine rohen $e->getMessage() in 500-Antworten der KI-API-Controller
 * - GUI-12: Keine redundanten #hex-Fallbacks in components.css, format_number() in changes/show.php, e($csrfToken), HTTPS-Secure in theme.js
 */
final class ComplianceAuditWave4HardeningTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testDocumentationAndGuidelinesSync();
        $this->testSec15HardeningInvariants();
        $this->testAi11AndAi12Invariants();
        $this->testGui12PolishInvariants();

        echo "[OK] ComplianceAuditWave4HardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testDocumentationAndGuidelinesSync(): void
    {
        $adr = (string) file_get_contents($this->rootDir . '/docs/architecture_decisions.md');
        $this->assertTrue(str_contains($adr, 'eines der 16 Module') || str_contains($adr, 'einem der 16 Module'), 'DOC-01: ADR §13 nennt exakt 16 SystemModule');
        foreach (SystemModule::cases() as $mod) {
            $this->assertTrue(str_contains($adr, '`' . $mod->name . '`'), "DOC-01: ADR §13 listet SystemModule::{$mod->name}");
        }
        $this->assertTrue(!str_contains($adr, '`SLA_ESCALATION`') && !str_contains($adr, '`WEBHOOKS`'), 'DOC-01: ADR §13 enthält keine nicht-existenten Module mehr');
        $this->assertTrue(str_contains($adr, 'X-Frame-Options: DENY') && str_contains($adr, "frame-ancestors 'none'"), 'DOC-03: ADR §4 dokumentiert DENY & frame-ancestors none');
        $this->assertTrue(str_contains($adr, '15 Prüfungen'), 'DOC-05: ADR §12 nennt 15 CI-Prüfungen');
        $this->assertTrue(str_contains($adr, "ESCAPE '!'"), 'DOC-05: ADR §8 dokumentiert portables ESCAPE \'!\'');

        foreach (['docs/hardening.md', 'docs/en/hardening.md'] as $rel) {
            $h = (string) file_get_contents($this->rootDir . '/' . $rel);
            $this->assertTrue(!str_contains($h, '`SAMEORIGIN`'), "DOC-03: {$rel} dokumentiert kein veraltetes SAMEORIGIN mehr");
            $this->assertTrue(!str_contains($h, "frame-ancestors 'self'"), "DOC-03: {$rel} dokumentiert kein veraltetes frame-ancestors 'self' mehr");
            $this->assertTrue(str_contains($h, 'axllent/mailpit:v1.22.3'), "DOC-08: {$rel} nennt einheitlich mailpit:v1.22.3");
        }

        $compose = (string) file_get_contents($this->rootDir . '/docker-compose.yml');
        $mailpitPos = strpos($compose, 'mailpit:');
        $this->assertTrue($mailpitPos !== false, 'DOC-03: mailpit-Service in docker-compose.yml vorhanden');
        $mailpitBlock = substr($compose, (int) $mailpitPos);
        $this->assertTrue(str_contains($mailpitBlock, 'cap_drop:') && str_contains($mailpitBlock, 'pids_limit: 256') && str_contains($mailpitBlock, 'mem_limit:'), 'DOC-03: mailpit setzt cap_drop, pids_limit und mem_limit');

        $secRules = (string) file_get_contents($this->rootDir . '/.agents/rules/security_guidelines.md');
        $this->assertTrue(str_contains($secRules, 'RoleService::isRolePrivileged()'), 'DOC-03: security_guidelines.md referenziert realen Methodennamen RoleService::isRolePrivileged()');

        foreach ([
            'docs/modules/admin/08_ai_assistant.md',
            'docs/en/modules/admin/08_ai_assistant.md',
            'docs/modules/user/08_ai_assistant.md',
            'docs/en/modules/user/08_ai_assistant.md',
        ] as $aiManual) {
            $content = (string) file_get_contents($this->rootDir . '/' . $aiManual);
            $this->assertTrue(!str_contains($content, 'LlmAssistantService'), "DOC-02: {$aiManual} enthält kein veraltetes LlmAssistantService");
            $this->assertTrue(!str_contains($content, '/api/deflection/suggest'), "DOC-02: {$aiManual} enthält keine veraltete Route /api/deflection/suggest");
            $this->assertTrue(!str_contains($content, 'ai.assistant.use'), "DOC-02: {$aiManual} enthält keine nicht-existente Permission ai.assistant.use");
            $this->assertTrue(!str_contains($content, 'LLM_BASE_URL'), "DOC-02: {$aiManual} enthält keine nicht-existente .env-Variable LLM_BASE_URL");
            $this->assertTrue(str_contains($content, 'vulnerability_triage_draft'), "DOC-02: {$aiManual} dokumentiert alle 8 AiTasks inkl. vulnerability_triage_draft");
        }

        foreach (['docs/ADMIN_MANUAL.md', 'docs/en/ADMIN_MANUAL.md'] as $admManual) {
            $content = (string) file_get_contents($this->rootDir . '/' . $admManual);
            $this->assertTrue(!str_contains($content, '{{ticket_title}}'), "DOC-04: {$admManual} enthält kein veraltetes {{ticket_title}}");
            $this->assertTrue(str_contains($content, '{{language}}') && str_contains($content, 'vulnerability_triage_draft'), "DOC-04: {$admManual} dokumentiert {{language}} und alle 8 AiTasks");
        }
    }

    private function testSec15HardeningInvariants(): void
    {
        $attSvc = (string) file_get_contents($this->rootDir . '/app/Services/AttachmentService.php');
        $this->assertTrue(!str_contains($attSvc, '0775'), 'SEC-15: AttachmentService nutzt 0750 statt 0775');
        $this->assertTrue(str_contains($attSvc, 'realpath($this->storageDir)'), 'SEC-15: AttachmentService::resolveAbsoluteFilePath() nutzt realpath()-Containment');

        $procSvc = (string) file_get_contents($this->rootDir . '/app/Services/AppProcurementService.php');
        $this->assertTrue(!str_contains($procSvc, '0775'), 'SEC-15: AppProcurementService nutzt 0750 statt 0775');

        $impSvc = (string) file_get_contents($this->rootDir . '/app/Services/ImportService.php');
        $this->assertTrue(!str_contains($impSvc, '0775'), 'SEC-15: ImportService nutzt 0750 statt 0775');

        $dockerfile = (string) file_get_contents($this->rootDir . '/Dockerfile');
        $this->assertTrue(!str_contains($dockerfile, 'sed -i "s|^APP_KEY='), 'SEC-15: Dockerfile setzt APP_KEY nicht über sed-Prozess-Argv');
        $this->assertTrue(str_contains($dockerfile, "fi\nchmod 700 /var/www/html/storage/ssl"), 'SEC-15: Dockerfile härtet storage/ssl auch im Non-Root-Betrieb (www-data)');

        $cmdbCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/CmdbController.php');
        $this->assertTrue(str_contains($cmdbCtrl, "header('Cache-Control: private, no-store, must-revalidate');"), 'SEC-15: CmdbController SVG-Label setzt Cache-Control: private, no-store');

        $respCore = (string) file_get_contents($this->rootDir . '/app/Core/Response.php');
        $this->assertTrue(str_contains($respCore, "http_response_code(\$statusCode);\n        self::sendSecurityHeaders();\n        header(\"Location:"), 'SEC-15: Response::redirect() sendet Security-Header');

        $oidcSvc = (string) file_get_contents($this->rootDir . '/app/Services/OidcAuthService.php');
        $this->assertTrue(str_contains($oidcSvc, "'prime256v1'") && str_contains($oidcSvc, "\$details['ec']['curve_name']"), 'SEC-15: OidcAuthService prüft EC-Kurve auch für x5c-JWKs');
    }

    private function testAi11AndAi12Invariants(): void
    {
        $smartJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/smart_search.js');
        $this->assertTrue(str_contains($smartJs, "t('smart_search.ai_badge'") && str_contains($smartJs, 'badge badge-info'), 'AI-11: smart_search.js zeigt explizites KI-Badge bei llm_enhanced');

        foreach ([
            'app/Controllers/Api/TicketAiApiController.php',
            'app/Controllers/Api/AppProcurementApiController.php',
            'app/Controllers/Api/SmartSearchApiController.php',
            'app/Controllers/Api/LlmApiController.php',
            'app/Controllers/Api/VulnerabilityApiController.php',
        ] as $ctrlRel) {
            $src = (string) file_get_contents($this->rootDir . '/' . $ctrlRel);
            $this->assertTrue(
                !preg_match('/jsonError\([^;]*\$e->getMessage\(\)[^;]*,\s*500\)/', $src),
                "AI-12: {$ctrlRel} gibt bei HTTP 500 kein rohes \$e->getMessage() an Clients aus"
            );
        }
    }

    private function testGui12PolishInvariants(): void
    {
        $compCss = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $this->assertTrue(!preg_match('/var\(\s*--[a-zA-Z0-9_-]+\s*,\s*#[0-9a-fA-F]{3,8}\s*\)/', $compCss), 'GUI-12: components.css enthält keine redundanten #hex-Fallbacks in var()');

        $chgShow = (string) file_get_contents($this->rootDir . '/views/changes/show.php');
        $this->assertTrue(!str_contains($chgShow, 'number_format('), 'GUI-12: views/changes/show.php nutzt format_number() statt number_format()');

        $themeJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/theme.js');
        $this->assertTrue(str_contains($themeJs, "window.location.protocol === 'https:' ? '; Secure' : ''"), 'GUI-12: theme.js setzt Secure-Flag im Cookie bei HTTPS');

        foreach ([
            'views/admin/transitions/index.php',
            'views/admin/settings/platform.php',
            'views/admin/settings/system.php',
            'views/admin/csat/index.php',
        ] as $viewRel) {
            $src = (string) file_get_contents($this->rootDir . '/' . $viewRel);
            $this->assertTrue(!preg_match('/<\?=\s*\$csrfToken\b/', $src), "GUI-12: {$viewRel} escaped \$csrfToken per e()");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ComplianceAuditWave4HardeningTest())->runAll();
}
