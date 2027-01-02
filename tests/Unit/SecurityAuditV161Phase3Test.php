<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\MarkdownHelper;
use App\Core\Request;
use App\Core\UrlSafetyValidator;
use App\DTOs\OidcDiscoveryDto;
use App\Enums\AiTask;
use App\Enums\ContractDocumentCategory;
use App\Enums\LlmProvider;
use App\Enums\SystemModule;
use App\Enums\WebhookPayloadFormat;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ScimException;
use App\Exceptions\ValidationException;
use App\Middleware\MaintenanceModeMiddleware;
use App\Models\AiTaskConfiguration;
use App\Models\CmdbApiKey;
use App\Models\LlmConfiguration;
use App\Models\OidcConfig;
use App\Models\ScimApiToken;
use App\Models\WebhookSubscription;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbApiKeyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ContractAttachmentRepository;
use App\Repositories\ContractRepository;
use App\Repositories\OidcConfigRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ScimMappingRepository;
use App\Repositories\ScimTokenRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Repositories\WebhookRepository;
use App\Services\AiConfigurationService;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\CmdbDiscoveryService;
use App\Services\ContractAttachmentService;
use App\Services\ModuleManagementService;
use App\Services\MsGraphClientService;
use App\Services\OidcAuthService;
use App\Services\ScimProvisioningService;
use App\Services\SmtpQueueService;
use App\Services\SslCertificateService;
use App\Services\Vulnerability\CsafFeedAdapter;
use App\Services\Vulnerability\VulnerabilityHttpClient;
use App\Services\WebhookQueueService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use ReflectionMethod;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Sicherheits-Regressionstests für das v1.6.1 Sicherheitsaudit – Phase 3 (SA-AUD-L01 bis SA-AUD-L10)
 * sowie die erweiterten CI-Regressions-Guardrails in bin/verify_docs.php.
 */
final class SecurityAuditV161Phase3Test
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testL01UrlSafetyAndSmtpPinning();
        $this->testL02MarkdownUrlAllowlist();
        $this->testL03XmlAndFeedParserLimits();
        $this->testL04SslAtomicKeyWriteAndPemLimit();
        $this->testL05DeadServiceCenterScopeFixed();
        $this->testL06AccessControlAndErrorLeakage();
        $this->testL07UploadsPathContainmentDownloadsAndMsGraph();
        $this->testL08AiDecryptOidcAzpPreviewAndLimitClamps();
        $this->testL09CliDeploySbomAndSmtpFromFallback();
        $this->testL10AuditIpRateLimitOraclesWebhookTruncationAndViews();
        $this->testCiRegressionGuardsPresent();

        echo "[OK] SecurityAuditV161Phase3Test: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    // =========================================================================
    // SA-AUD-L01: RFC-1123 Host-Allowlist, Alibaba Metadata, IPv6-Unwrap & SMTP-Pinning
    // =========================================================================

    private function testL01UrlSafetyAndSmtpPinning(): void
    {
        // Gültige RFC-1123 Hostnamen & IPs akzeptiert
        $this->assertEquals('mail.example.com', UrlSafetyValidator::assertSafeHost('mail.example.com', allowPrivate: true, contextLabel: 'SMTP', resolveDns: false), 'L01: Regulärer Hostname');
        $this->assertEquals('SUB-1.Example.ORG', UrlSafetyValidator::assertSafeHost('SUB-1.Example.ORG', allowPrivate: true, contextLabel: 'SMTP', resolveDns: false), 'L01: Mixed-Case RFC-1123 Hostname');
        $this->assertEquals('203.0.113.10', UrlSafetyValidator::assertSafeHost('203.0.113.10', allowPrivate: false, contextLabel: 'SMTP', resolveDns: false), 'L01: Gültige IPv4');
        $this->assertEquals('[2001:db8::1]', UrlSafetyValidator::assertSafeHost('[2001:db8::1]', allowPrivate: false, contextLabel: 'SMTP', resolveDns: false), 'L01: Gültige geklammerte IPv6');

        // Ungültige Hostnamen via strikter Allowlist abgelehnt
        foreach ([
            '-leading-hyphen.example',
            'trailing-hyphen-.example',
            'double..dot.example',
            'host name.example',
            "host'inject.example",
            'host;cmd.example',
            str_repeat('a.', 130) . 'com',
        ] as $badHost) {
            $this->assertThrows(
                static fn(): string => UrlSafetyValidator::assertSafeHost($badHost, allowPrivate: true, contextLabel: 'Test', resolveDns: false),
                ValidationException::class,
                "L01: Ungültiger Host '{$badHost}' muss abgelehnt werden"
            );
        }

        // Alibaba Cloud Metadata (100.100.100.200) auch bei allowPrivate=true zwingend geblockt
        $this->assertThrows(
            static fn(): string => UrlSafetyValidator::assertSafeHost('100.100.100.200', allowPrivate: true, contextLabel: 'Test', resolveDns: false),
            ValidationException::class,
            'L01: Alibaba Cloud Metadata IP muss auch bei allowPrivate=true blockiert werden'
        );

        // RFC 2765 IPv4-translated IPv6 (::ffff:0:0:0/96)
        $this->assertThrows(
            static fn(): string => UrlSafetyValidator::assertSafeHost('::ffff:0:169.254.169.254', allowPrivate: true, contextLabel: 'Test', resolveDns: false),
            ValidationException::class,
            'L01: RFC 2765 ::ffff:0:169.254.169.254 muss blockiert werden'
        );
        $this->assertThrows(
            static fn(): string => UrlSafetyValidator::assertSafeHost('::ffff:0:10.0.0.1', allowPrivate: false, contextLabel: 'Test', resolveDns: false),
            ValidationException::class,
            'L01: RFC 2765 ::ffff:0:10.0.0.1 muss im Public-Modus blockiert werden'
        );

        // NAT64 /48 (RFC 8215 / RFC 6052: 64:ff9b:1::/48)
        $this->assertThrows(
            static fn(): string => UrlSafetyValidator::assertSafeHost('64:ff9b:1::a9fe:a9fe', allowPrivate: true, contextLabel: 'Test', resolveDns: false),
            ValidationException::class,
            'L01: NAT64 /96-Embedded Metadata 64:ff9b:1::a9fe:a9fe muss blockiert werden'
        );
        $this->assertThrows(
            static fn(): string => UrlSafetyValidator::assertSafeHost('64:ff9b:1:a9fe:00a9:fe00::', allowPrivate: true, contextLabel: 'Test', resolveDns: false),
            ValidationException::class,
            'L01: NAT64 /48-Embedded Metadata (RFC 6052 Bytes 6..10) muss blockiert werden'
        );

        // resolveSafeHostIp() für IP-Literal & Blockierung verbotener Ziele
        $resolvedIpInfo = UrlSafetyValidator::resolveSafeHostIp('203.0.113.42', allowPrivate: false, contextLabel: 'SMTP', requireDnsResolution: true);
        $this->assertEquals('203.0.113.42', $resolvedIpInfo['connect_ip'], 'L01: resolveSafeHostIp() liefert sichere Public-IP');
        $this->assertThrows(
            static fn(): array => UrlSafetyValidator::resolveSafeHostIp('169.254.169.254', allowPrivate: true, contextLabel: 'SMTP', requireDnsResolution: true),
            ValidationException::class,
            'L01: resolveSafeHostIp() blockiert Link-Local Metadata-IP'
        );

        // SmtpClient nutzt IP-Pinning + TLS peer_name
        $smtpSrc = $this->readProjectFile('app/Core/SmtpClient.php');
        $this->assertTrue(str_contains($smtpSrc, 'UrlSafetyValidator::resolveSafeHostIp('), 'L01: SmtpClient nutzt resolveSafeHostIp()');
        $this->assertTrue(str_contains($smtpSrc, "'peer_name'"), 'L01: SmtpClient erhält TLS peer_name bei IP-Pinning');
    }

    // =========================================================================
    // SA-AUD-L02: MarkdownHelper strikte URL-Allowlist (synchron zu View::safeHref)
    // =========================================================================

    private function testL02MarkdownUrlAllowlist(): void
    {
        $dangerousLinks = [
            '\\/evil.example/phish',
            '/\evil.example/phish',
            '/%5cevil.example/phish',
            "\x01//evil.example/phish",
            'blob:https://evil.example/uuid',
            'javascript:alert(1)',
            'vbscript:msgbox(1)',
            'data:text/html,<script>alert(1)</script>',
            'customproto:foo',
        ];

        foreach ($dangerousLinks as $url) {
            $rendered = MarkdownHelper::render("[Click]({$url})");
            $this->assertTrue(
                !str_contains($rendered, 'evil.example')
                && !str_contains(strtolower($rendered), 'javascript:')
                && !str_contains(strtolower($rendered), 'vbscript:')
                && !str_contains(strtolower($rendered), 'blob:')
                && !str_contains(strtolower($rendered), 'customproto:'),
                "L02: Gefährlicher Markdown-Link '{$url}' darf nicht als klickbares href gerendert werden (Ausgabe: {$rendered})"
            );
        }

        // Sichere URLs funktionieren weiterhin
        $safeHtml = MarkdownHelper::render('[Docs](https://serviceanker.example/guide) [Mail](mailto:support@example.org) [Jump](#top) [Rel](/tickets/42)');
        $this->assertTrue(str_contains($safeHtml, 'href="https://serviceanker.example/guide"'), 'L02: https-Link bleibt erlaubt');
        $this->assertTrue(str_contains($safeHtml, 'href="mailto:support@example.org"'), 'L02: mailto-Link bleibt erlaubt');
        $this->assertTrue(str_contains($safeHtml, 'href="#top"'), 'L02: Anker-Link bleibt erlaubt');
        $this->assertTrue(str_contains($safeHtml, 'href="/tickets/42"'), 'L02: Interner Pfad bleibt erlaubt');

        // normalizeDocLink() weist gefährliche Ziel-URLs ebenfalls ab
        $this->assertEquals('#', MarkdownHelper::normalizeDocLink('\/evil.example/x', '/docs', 'USER_MANUAL.md'), 'L02: normalizeDocLink blockt \\/evil');
        $this->assertEquals('#', MarkdownHelper::normalizeDocLink('blob:https://evil.example/1', '/docs', 'USER_MANUAL.md'), 'L02: normalizeDocLink blockt blob:');
        $this->assertEquals('#', MarkdownHelper::normalizeDocLink("\x00//evil.example", '/docs', 'USER_MANUAL.md'), 'L02: normalizeDocLink blockt NUL+//');
    }

    // =========================================================================
    // SA-AUD-L03: XML-Fallback & Feed-Parser Tiefen-/Knoten-/Record-Limits
    // =========================================================================

    private function testL03XmlAndFeedParserLimits(): void
    {
        // NUL-Bytes und UTF-16/UTF-32 BOMs vor DOCTYPE-Prüfung ablehnen
        $this->assertThrows(
            static fn() => VulnerabilityHttpClient::parseXmlSafely("<root>\0</root>"),
            ValidationException::class,
            'L03: XML mit NUL-Byte muss abgelehnt werden'
        );
        $this->assertThrows(
            static fn() => VulnerabilityHttpClient::parseXmlSafely("\xFF\xFE<root/>"),
            ValidationException::class,
            'L03: XML mit UTF-16 LE BOM muss abgelehnt werden'
        );
        $this->assertThrows(
            static fn() => VulnerabilityHttpClient::parseXmlSafely("\xFE\xFF<root/>"),
            ValidationException::class,
            'L03: XML mit UTF-16 BE BOM muss abgelehnt werden'
        );

        // Fallback-Parser: Tiefe > 64 ablehnen
        $fallbackMethod = new ReflectionMethod(VulnerabilityHttpClient::class, 'parseXmlFallback');
        $fallbackMethod->setAccessible(true);

        $deepXml = str_repeat('<a>', 66) . 'x' . str_repeat('</a>', 66);
        $this->assertThrows(
            static fn() => $fallbackMethod->invoke(null, $deepXml),
            ValidationException::class,
            'L03: XML-Fallback-Parser muss Tiefe > 64 ablehnen'
        );

        // Moderates XML bleibt parsbar
        $okXml = '<feed><entry><title>OK</title></entry></feed>';
        $parsed = $fallbackMethod->invoke(null, $okXml);
        $this->assertTrue($parsed !== null, 'L03: Reguläres XML wird korrekt geparst');

        // CSAF: Tief verschachtelter product_tree (> 32) führt zu keinem Stack-Overflow; JSON-Tiefe > 64 abgelehnt
        $csaf = new CsafFeedAdapter('cert_bund');
        $nestedBranch = ['category' => 'product_version', 'name' => '1.0', 'product' => ['product_id' => 'P1', 'name' => 'App 1.0']];
        for ($i = 0; $i < 40; $i++) {
            $nestedBranch = ['category' => 'vendor', 'name' => "V{$i}", 'branches' => [$nestedBranch]];
        }
        $csafDoc = [
            'document' => [
                'title' => 'Deep CSAF Test',
                'tracking' => ['id' => 'WID-TEST-1', 'initial_release_date' => '2026-01-01T00:00:00Z'],
            ],
            'product_tree' => ['branches' => [$nestedBranch]],
            'vulnerabilities' => [],
        ];
        // Tiefe des JSON-Arrays ist > 64 (40 branches * 2 Ebenen = ~85), daher lehnt json_decode(..., depth: 64) es ab
        $this->assertThrows(
            static fn(): array => $csaf->parseOfflinePayload(json_encode($csafDoc, JSON_THROW_ON_ERROR)),
            ValidationException::class,
            'L03: CSAF-JSON mit Tiefe > 64 wird sicher abgelehnt'
        );

        // 20 Ebenen (~44 JSON-Tiefe) sind JSON-valide, werden aber durch MAX_PRODUCT_TREE_DEPTH sicher begrenzt
        $moderateBranch = ['category' => 'product_version', 'name' => '1.0', 'product' => ['product_id' => 'P1', 'name' => 'App 1.0']];
        for ($i = 0; $i < 18; $i++) {
            $moderateBranch = ['category' => 'vendor', 'name' => "V{$i}", 'branches' => [$moderateBranch]];
        }
        $csafDoc['product_tree'] = ['branches' => [$moderateBranch]];
        $parsedCsaf = $csaf->parseOfflinePayload(json_encode($csafDoc, JSON_THROW_ON_ERROR));
        $this->assertEquals(1, count($parsedCsaf), 'L03: Moderates CSAF-Dokument wird sauber geparst');

        // Alle Offline-Adapter erzwingen Record-Caps
        foreach ([
            'app/Services/Vulnerability/FirstEpssFeedAdapter.php',
            'app/Services/Vulnerability/CisaKevFeedAdapter.php',
            'app/Services/Vulnerability/NvdCveFeedAdapter.php',
            'app/Services/Vulnerability/CertBundRssFeedAdapter.php',
            'app/Services/Vulnerability/CsafFeedAdapter.php',
        ] as $adapterRel) {
            $src = $this->readProjectFile($adapterRel);
            $this->assertTrue(str_contains($src, 'MAX_OFFLINE_'), "L03: {$adapterRel} definiert MAX_OFFLINE_* Obergrenze");
        }
    }

    // =========================================================================
    // SA-AUD-L04: Atomares 0600-Key-Write ohne Symlink-Follow & 256 KiB PEM-Limit
    // =========================================================================

    private function testL04SslAtomicKeyWriteAndPemLimit(): void
    {
        $tmpDir = sys_get_temp_dir() . '/sa_phase3_ssl_' . bin2hex(random_bytes(6));
        mkdir($tmpDir, 0700, true);
        $outsideFile = $tmpDir . '/outside_secret.txt';
        file_put_contents($outsideFile, 'DO_NOT_OVERWRITE');
        $sslDir = $tmpDir . '/ssl';
        mkdir($sslDir, 0700, true);

        try {
            $dummyPdo = $this->createDummyPdo();
            $svc = new SslCertificateService(pdo: $dummyPdo, storageDir: $sslDir);
            $writeMethod = new ReflectionMethod(SslCertificateService::class, 'writeCertificateFiles');
            $writeMethod->setAccessible(true);

            // Fall 1: Symlink auf privkey.pem muss abgelehnt werden, Zieldatei bleibt unberührt
            symlink($outsideFile, $sslDir . '/privkey.pem');
            $this->assertThrows(
                static fn() => $writeMethod->invoke($svc, 'CERT-PEM', 'PRIVATE-KEY-PEM', null),
                RuntimeException::class,
                'L04: Symlink privkey.pem muss RuntimeException werfen'
            );
            $this->assertEquals('DO_NOT_OVERWRITE', (string) file_get_contents($outsideFile), 'L04: Symlink-Ziel wurde nicht überschrieben');
            unlink($sslDir . '/privkey.pem');

            // Fall 2: Reguläres Schreiben erzeugt 0600 privkey.pem ohne .tmp-Reste
            $writeMethod->invoke($svc, 'CERT-PEM', 'PRIVATE-KEY-PEM', null);
            $keyPath = $sslDir . '/privkey.pem';
            $this->assertTrue(is_file($keyPath), 'L04: privkey.pem wurde erzeugt');
            $this->assertEquals("PRIVATE-KEY-PEM\n", (string) file_get_contents($keyPath), 'L04: privkey.pem Inhalt exakt');
            $perms = fileperms($keyPath) & 0777;
            $this->assertEquals(0600, $perms, 'L04: privkey.pem besitzt strikte Dateirechte 0600');
            $leftoverTmp = glob($sslDir . '/privkey.pem.tmp.*') ?: [];
            $this->assertEquals(0, count($leftoverTmp), 'L04: Keine temporären Schlüsseldateien verbleiben');
        } finally {
            $this->removeDirRecursive($tmpDir);
        }

        // SystemSettingsController erzwingt 256 KiB Limit für PEM-Uploads & Textfelder
        $settingsCtrlSrc = $this->readProjectFile('app/Controllers/Admin/SystemSettingsController.php');
        $this->assertTrue(str_contains($settingsCtrlSrc, '262144') || str_contains($settingsCtrlSrc, '262_144'), 'L04: SystemSettingsController erzwingt 256 KiB PEM-Größenlimit');
    }

    // =========================================================================
    // SA-AUD-L05: Tote Scope-Methode in MacroApiController & WebhookController behoben
    // =========================================================================

    private function testL05DeadServiceCenterScopeFixed(): void
    {
        foreach ([
            'app/Controllers/Api/MacroApiController.php',
            'app/Controllers/Admin/WebhookController.php',
        ] as $rel) {
            $src = $this->readProjectFile($rel);
            $this->assertTrue(!str_contains($src, 'resolveVisibleServiceCenterIdsForUser'), "L05: {$rel} ruft nicht mehr die nicht-existente Methode resolveVisibleServiceCenterIdsForUser auf");
            $this->assertTrue(str_contains($src, 'resolveAccessibleCenterIds('), "L05: {$rel} nutzt resolveAccessibleCenterIds()");
        }
    }

    // =========================================================================
    // SA-AUD-L06: Wartungs-Bypass, KB-Helpful-Sichtbarkeit, MailMonitor & 500-Error-Leaks
    // =========================================================================

    private function testL06AccessControlAndErrorLeakage(): void
    {
        $tmpDir = sys_get_temp_dir() . '/sa_phase3_maint_' . bin2hex(random_bytes(6));
        mkdir($tmpDir . '/storage', 0700, true);
        $flagPath = $tmpDir . '/storage/maintenance.flag';
        file_put_contents($flagPath, json_encode(['reason' => 'Wartungstest']));

        $origSession = $_SESSION ?? [];
        $origServer = $_SERVER;
        try {
            $mw = new MaintenanceModeMiddleware($flagPath);

            // Agent (Nicht-Admin ohne system.settings) darf /admin/settings/positions NICHT passieren
            $_SESSION = ['user_id' => 7, 'role_slug' => 'agent', 'permissions' => ['org.positions.manage']];
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/admin/settings/positions';
            $reqPositions = new Request();
            $this->assertTrue(!$mw->isAllowed($reqPositions), 'L06: Nicht-Admin darf /admin/settings/positions während Wartung nicht umgehen');

            // /api/admin/maintenance/status bleibt erreichbar
            $_SERVER['REQUEST_URI'] = '/api/admin/maintenance/status';
            $reqMaintApi = new Request();
            $this->assertTrue($mw->isAllowed($reqMaintApi), 'L06: /api/admin/maintenance/status bleibt erreichbar');

            // System-Admin darf weiterhin zugreifen
            $_SESSION = ['user_id' => 1, 'role_slug' => 'admin', 'permissions' => ['*']];
            $_SERVER['REQUEST_URI'] = '/admin/settings/positions';
            $this->assertTrue($mw->isAllowed(new Request()), 'L06: System-Admin darf während Wartung weiterarbeiten');
        } finally {
            $_SESSION = $origSession;
            $_SERVER = $origServer;
            $this->removeDirRecursive($tmpDir);
        }

        // KB helpful() prüft interne Sichtbarkeit wie show()
        $kbSrc = $this->readProjectFile('app/Controllers/KnowledgeBaseController.php');
        $this->assertTrue(
            preg_match('/function\s+helpful\b.*?getArticleById\(.*?!\$article->isPublic.*?\$canViewInternal.*?incrementHelpful/s', $kbSrc) === 1,
            'L06: KnowledgeBaseController::helpful() prüft isPublic & $canViewInternal vor incrementHelpful()'
        );

        // MailMonitorService prüft Service-Center-Scope auch auf bestehendem Ziel-Ticket
        $mmSrc = $this->readProjectFile('app/Services/MailMonitorService.php');
        $this->assertTrue(
            str_contains($mmSrc, '$this->checkCenterScope($existingTicket->serviceCenterId'),
            'L06: MailMonitorService::releaseOrReprocessMail() prüft Scope auf bestehendem Ticket'
        );

        // Keine rohen $e->getMessage()-Leaks in HTTP-500-Antworten der geprüften Controller
        foreach ([
            'app/Controllers/Api/StatusApiController.php',
            'app/Controllers/StatusPageController.php',
            'app/Controllers/Api/MailMonitorApiController.php',
        ] as $rel) {
            $src = $this->readProjectFile($rel);
            $this->assertTrue(
                !preg_match('/[\'"](?:error|message)[\'"]\s*=>\s*\$e->getMessage\s*\(\)/', $src),
                "L06: {$rel} gibt kein rohes \$e->getMessage() im 500-Response zurück"
            );
        }
    }

    // =========================================================================
    // SA-AUD-L07: Uploads (fail-closed finfo), Pfad-Containment, Downloads & MS Graph
    // =========================================================================

    private function testL07UploadsPathContainmentDownloadsAndMsGraph(): void
    {
        $tmpDir = sys_get_temp_dir() . '/sa_phase3_paths_' . bin2hex(random_bytes(6));
        $allowedDir = $tmpDir . '/procurement';
        $contractDir = $tmpDir . '/contracts';
        $attachDir = $tmpDir . '/attachments';
        $outsideDir = $tmpDir . '/outside';
        mkdir($allowedDir, 0700, true);
        mkdir($contractDir, 0700, true);
        mkdir($attachDir, 0700, true);
        mkdir($outsideDir, 0700, true);

        try {
            $outsideSecret = $outsideDir . '/secret.pdf';
            file_put_contents($outsideSecret, '%PDF-1.4 secret');

            $symlinkInside = $allowedDir . '/link.pdf';
            symlink($outsideSecret, $symlinkInside);

            $dummyPdo = $this->createDummyPdo();
            $contractSvc = new ContractAttachmentService(
                pdo:                  $dummyPdo,
                contractRepository:   new ContractRepository($dummyPdo),
                attachmentRepository: new ContractAttachmentRepository($dummyPdo),
                auditLogRepository:   new AuditLogRepository($dummyPdo),
                clock:                $this->fixedClock(),
                storageBaseDir:       $contractDir,
            );

            // Datei außerhalb von $allowedSourceBaseDir muss null liefern
            $resOutside = $contractSvc->copyFromProcurementAttachment(
                contractId:           1,
                actorUserId:          1,
                sourcePath:           $outsideSecret,
                originalFilename:     'secret.pdf',
                mimeType:             'application/pdf',
                category:             ContractDocumentCategory::OTHER,
                allowedSourceBaseDir: $allowedDir,
            );
            $this->assertEquals(null, $resOutside, 'L07: copyFromProcurementAttachment() blockiert Quelle außerhalb von allowedSourceBaseDir');

            // Symlink innerhalb von $allowedSourceBaseDir muss ebenfalls null liefern
            $resSymlink = $contractSvc->copyFromProcurementAttachment(
                contractId:           1,
                actorUserId:          1,
                sourcePath:           $symlinkInside,
                originalFilename:     'link.pdf',
                mimeType:             'application/pdf',
                category:             ContractDocumentCategory::OTHER,
                allowedSourceBaseDir: $allowedDir,
            );
            $this->assertEquals(null, $resSymlink, 'L07: copyFromProcurementAttachment() blockiert Symlink-Quellen');

            // AttachmentService::deletePhysicalFile() darf Symlink nicht löschen und Zieldatei nicht anrühren
            $attachSvc = new AttachmentService(
                ticketRepository: new TicketRepository($dummyPdo),
                clock:            $this->fixedClock(),
                storageDir:       $attachDir,
            );
            $attachLink = $attachDir . '/evil_link.pdf';
            symlink($outsideSecret, $attachLink);
            $attachSvc->deletePhysicalFile('evil_link.pdf');
            $this->assertTrue(is_link($attachLink), 'L07: deletePhysicalFile() fasst Symlinks nicht an');
            $this->assertTrue(is_file($outsideSecret), 'L07: Symlink-Ziel bleibt unversehrt');

            // Reguläre Datei im storageDir wird gelöscht
            $regularFile = $attachDir . '/regular_ok.pdf';
            file_put_contents($regularFile, 'ok');
            $attachSvc->deletePhysicalFile('regular_ok.pdf');
            $this->assertTrue(!file_exists($regularFile), 'L07: deletePhysicalFile() löscht reguläre Datei innerhalb storageDir');
        } finally {
            $this->removeDirRecursive($tmpDir);
        }

        // MsGraphClientService: Path-Traversal-Segmente ablehnen & rawurlencode nutzen
        $capturedUrls = [];
        $graphClient = new MsGraphClientService(
            clock:       $this->fixedClock(),
            httpHandler: static function (string $method, string $url) use (&$capturedUrls): array {
                $capturedUrls[] = $url;
                return ['status' => 200, 'body' => json_encode(['id' => 'f1', 'displayName' => 'My Folder', 'totalItemCount' => 1, 'unreadItemCount' => 0]), 'headers' => []];
            },
        );

        $this->assertThrows(
            static fn() => $graphClient->acquireToken('../evil-tenant', 'client', 'secret'),
            RuntimeException::class,
            'L07: MsGraphClientService lehnt Path-Traversal in tenantId ab'
        );
        $this->assertThrows(
            static fn() => $graphClient->fetchFolderInfo('tok', 'user/../../other@example.com', 'Inbox'),
            RuntimeException::class,
            'L07: MsGraphClientService lehnt Slash/Traversal in mailboxUpn ab'
        );
        $graphClient->fetchFolderInfo('tok', 'help desk@example.com', 'My Folder');
        $this->assertEquals(1, count($capturedUrls), 'L07: Regulärer Graph-Request wurde abgesetzt');
        $this->assertTrue(
            str_contains($capturedUrls[0], 'help%20desk%40example.com') && str_contains($capturedUrls[0], '/mailFolders/My%20Folder'),
            'L07: MsGraphClientService kodiert Pfadsegmente strikt via rawurlencode (%20 statt +)'
        );

        // Downloads über Response::download() & gehärtete Dossier-CSP
        $this->assertTrue(str_contains($this->readProjectFile('app/Controllers/ContractController.php'), 'Response::download('), 'L07: ContractController delegiert Download an Response::download()');
        $this->assertTrue(str_contains($this->readProjectFile('app/Controllers/ChangeController.php'), 'Response::download('), 'L07: ChangeController delegiert Download an Response::download()');
        $this->assertTrue(
            str_contains($this->readProjectFile('app/Controllers/AppProcurementController.php'), "Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'"),
            'L07: AppProcurementController setzt gehärtete Dossier-CSP'
        );
    }

    // =========================================================================
    // SA-AUD-L08: Fail-Closed AI-Decrypt, OIDC azp (Single-Audience), Watchlist-Body & LIMIT-Clamp
    // =========================================================================

    private function testL08AiDecryptOidcAzpPreviewAndLimitClamps(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00Z');
        $corruptedGlobal = new LlmConfiguration(
            id:                 1,
            isEnabled:          true,
            provider:           LlmProvider::OPENAI_COMPATIBLE,
            apiUrl:             'https://api.openai.com/v1',
            modelName:          'gpt-4o-mini',
            apiKey:             null,
            timeoutSeconds:     3,
            temperature:        0.1,
            systemPrompt:       'Test',
            lastTestedAt:       null,
            lastTestStatus:     null,
            lastTestMessage:    null,
            createdAt:          $now,
            updatedAt:          $now,
            hasEncryptedApiKey: true,
            apiKeyEncrypted:    'enc:v1:corrupted_invalid_ciphertext',
        );
        $taskCfg = new AiTaskConfiguration(
            id:             1,
            task:           AiTask::SMART_SEARCH,
            isEnabled:      true,
            provider:       LlmProvider::OPENAI_COMPATIBLE,
            apiUrl:         null,
            modelName:      'gpt-4o-mini',
            temperature:    0.1,
            maxTokens:      256,
            timeoutSeconds: 3,
            systemPrompt:   'Test',
            createdAt:      $now,
            updatedAt:      $now,
        );

        $this->assertThrows(
            static fn(): array => AiConfigurationService::resolveEndpointForTask($taskCfg, $corruptedGlobal),
            RuntimeException::class,
            'L08: resolveEndpointForTask() muss bei korruptem verschlüsseltem API-Key fail-closed werfen'
        );

        $aiSvcSrc = $this->readProjectFile('app/Services/AiConfigurationService.php');
        $this->assertTrue(substr_count($aiSvcSrc, 'resolveApiKeyOrFail()') >= 4, 'L08: AiConfigurationService nutzt resolveApiKeyOrFail() konsistent (inkl. listInstalledModels & testGlobalConnection)');

        // OIDC Single-Audience azp-Prüfung (OIDC Core 1.0 §3.1.3.7 #5)
        $rsaKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertTrue($rsaKey !== false, 'L08: Ephemerer RSA-Testschlüssel erzeugt');
        $rsaDetails = openssl_pkey_get_details($rsaKey);
        $this->assertTrue(is_array($rsaDetails) && isset($rsaDetails['rsa']['n'], $rsaDetails['rsa']['e']), 'L08: RSA-Key-Details verfügbar');

        $b64url = static fn(string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $jwksPayload = json_encode([
            'keys' => [[
                'kty' => 'RSA',
                'kid' => 'test-kid-1',
                'use' => 'sig',
                'alg' => 'RS256',
                'n'   => $b64url($rsaDetails['rsa']['n']),
                'e'   => $b64url($rsaDetails['rsa']['e']),
            ]],
        ], JSON_THROW_ON_ERROR);

        $signJwt = static function (array $claims) use ($rsaKey, $b64url): string {
            $header = $b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'test-kid-1'], JSON_THROW_ON_ERROR));
            $payload = $b64url(json_encode($claims, JSON_THROW_ON_ERROR));
            $sig = '';
            openssl_sign($header . '.' . $payload, $sig, $rsaKey, OPENSSL_ALGO_SHA256);
            return $header . '.' . $payload . '.' . $b64url($sig);
        };

        $dummyPdo = $this->createDummyPdo();
        $oidcService = new OidcAuthService(
            pdo:                  $dummyPdo,
            userRepository:       new UserRepository($dummyPdo),
            oidcConfigRepository: new OidcConfigRepository($dummyPdo),
            roleRepository:       new RoleRepository($dummyPdo),
            auditLogger:          new AuditLoggerService(new AuditLogRepository($dummyPdo), $this->fixedClock($now)),
            clock:                $this->fixedClock($now),
            httpTransport:        static fn(string $url): array => ['status' => 200, 'body' => $jwksPayload],
        );
        $oidcConfig = new OidcConfig(
            id:                    1,
            providerName:          'TestIdP',
            isEnabled:             true,
            discoveryUrl:          'https://idp.example.org/.well-known/openid-configuration',
            clientId:              'serviceanker-client',
            clientSecretEncrypted: '',
            scopes:                'openid profile email',
            claimMapping:          [],
            defaultRoleId:         3,
            defaultRoleName:       'requester',
            enforceMfaRoles:       [],
            createdAt:             $now,
            updatedAt:             $now,
        );
        $discovery = new OidcDiscoveryDto(
            issuer:                'https://idp.example.org',
            authorizationEndpoint: 'https://idp.example.org/auth',
            tokenEndpoint:         'https://idp.example.org/token',
            jwksUri:               'https://idp.example.org/jwks.json',
        );

        $baseClaims = [
            'iss' => 'https://idp.example.org',
            'sub' => 'user-123',
            'aud' => 'serviceanker-client',
            'exp' => $now->getTimestamp() + 300,
            'iat' => $now->getTimestamp(),
        ];

        // Single-Audience ohne azp -> gültig
        $claimsOkNoAzp = $oidcService->verifyAndDecodeIdToken($signJwt($baseClaims), $oidcConfig, $discovery, null);
        $this->assertEquals('user-123', $claimsOkNoAzp['sub'], 'L08: Single-Audience ohne azp akzeptiert');

        // Single-Audience mit passendem azp -> gültig
        $claimsOkMatchingAzp = $oidcService->verifyAndDecodeIdToken($signJwt($baseClaims + ['azp' => 'serviceanker-client']), $oidcConfig, $discovery, null);
        $this->assertEquals('user-123', $claimsOkMatchingAzp['sub'], 'L08: Single-Audience mit passendem azp akzeptiert');

        // Single-Audience mit fremdem azp -> MUSS abgelehnt werden!
        $this->assertThrows(
            static fn(): array => $oidcService->verifyAndDecodeIdToken($signJwt($baseClaims + ['azp' => 'other-client']), $oidcConfig, $discovery, null),
            ValidationException::class,
            'L08: Single-Audience mit abweichendem azp muss abgelehnt werden'
        );

        // VulnerabilityApiController::previewWatchlist() nutzt $request->rawBody() + Tiefe 64
        $vulnApiSrc = $this->readProjectFile('app/Controllers/Api/VulnerabilityApiController.php');
        $this->assertTrue(str_contains($vulnApiSrc, '$request->rawBody()'), 'L08: VulnerabilityApiController nutzt begrenztes $request->rawBody()');
        $this->assertTrue(str_contains($vulnApiSrc, 'json_decode($rawBody, true, 64)'), 'L08: VulnerabilityApiController begrenzt JSON-Tiefe auf 64');

        // LIMIT-Clamping in den 4 Repositories
        foreach ([
            'app/Repositories/MajorIncidentRepository.php',
            'app/Repositories/ProblemRepository.php',
            'app/Repositories/UserRepository.php',
            'app/Repositories/ReportingRepository.php',
        ] as $repoRel) {
            $repoSrc = $this->readProjectFile($repoRel);
            $this->assertTrue(
                str_contains($repoSrc, 'min(500,') || str_contains($repoSrc, 'min(1000,'),
                "L08: {$repoRel} clampt LIMIT nach oben"
            );
        }
    }

    // =========================================================================
    // SA-AUD-L09: CLI Echo/APP_KEY, deploy.sh/ps1 ACL/umask, SBOM & MAIL_FROM_* Fallback
    // =========================================================================

    private function testL09CliDeploySbomAndSmtpFromFallback(): void
    {
        $cliSrc = $this->readProjectFile('cli/setup_baremetal.php');
        $this->assertTrue(str_contains($cliSrc, 'stty -echo') && str_contains($cliSrc, 'stty echo'), 'L09: setup_baremetal.php maskiert geheime TTY-Eingaben via stty -echo');
        $this->assertTrue(!str_contains($cliSrc, 'substr($key, 0, 8)') && str_contains($cliSrc, '[configured]'), 'L09: setup_baremetal.php gibt kein APP_KEY-Präfix aus');

        $deploySh = $this->readProjectFile('deploy.sh');
        $this->assertTrue(str_contains($deploySh, 'umask 077'), 'L09: deploy.sh erzeugt .env unter umask 077');

        $deployPs1 = $this->readProjectFile('deploy.ps1');
        $this->assertTrue(str_starts_with($deployPs1, "\xEF\xBB\xBF"), 'L09: deploy.ps1 behält führende UTF-8-BOM');
        $aclPos = strpos($deployPs1, 'Protect-EnvFileAcl $EnvFile');
        $writePos = strpos($deployPs1, 'Set-Content -Path $EnvFile -Value (Get-Content');
        $this->assertTrue($aclPos !== false && $writePos !== false && $aclPos < $writePos, 'L09: deploy.ps1 härtet ACL der leeren .env vor dem Schreiben');

        $sbomSh = $this->readProjectFile('bin/serviceanker-linux-sbom.sh');
        $this->assertTrue(str_contains($sbomSh, '-L "$OUTPUT_FILE"'), 'L09: serviceanker-linux-sbom.sh verweigert Symlink-Ausgabedateien');
        $this->assertTrue(str_contains($sbomSh, '--tlsv1.2'), 'L09: serviceanker-linux-sbom.sh erzwingt --tlsv1.2');

        $dockerfile = $this->readProjectFile('Dockerfile');
        $this->assertTrue(preg_match('/^ARG\s+PHP_BASE_IMAGE=php:8\.4\.29-apache-bookworm@sha256:[a-f0-9]{64}\s*$/m', $dockerfile) === 1, 'L09: Dockerfile pinnt PHP_BASE_IMAGE per Multi-Arch-SHA256-Digest');
        $composeYml = $this->readProjectFile('docker-compose.yml');
        $this->assertTrue(preg_match('/^\s*image:\s*mysql:8\.4\.13\.1@sha256:[a-f0-9]{64}\s*$/m', $composeYml) === 1, 'L09: docker-compose.yml pinnt mysql:8.4.13.1 per SHA256-Digest');
        $this->assertTrue(preg_match('/^\s*image:\s*axllent\/mailpit:v1\.35\.2@sha256:[a-f0-9]{64}\s*$/m', $composeYml) === 1, 'L09: docker-compose.yml pinnt axllent/mailpit:v1.35.2 per SHA256-Digest');

        $docsReq = $this->readProjectFile('website/requirements-docs.txt');
        $this->assertTrue(str_contains($docsReq, 'mkdocs-material==') && str_contains($docsReq, '--hash=sha256:'), 'L09: website/requirements-docs.txt pinnt mkdocs-material mit SHA-256-Hashes');
        foreach (['.github/workflows/documentation-check.yml', '.github/workflows/pages.yml'] as $wfRel) {
            $wfSrc = $this->readProjectFile($wfRel);
            $this->assertTrue(str_contains($wfSrc, 'pip install --require-hashes -r website/requirements-docs.txt'), "L09: {$wfRel} nutzt --require-hashes mit website/requirements-docs.txt");
            $this->assertTrue(!str_contains($wfSrc, 'mkdocs-material>=9.5'), "L09: {$wfRel} installiert mkdocs-material nicht mehr ungepinnt");
        }

        // SmtpQueueService respektiert MAIL_FROM_ADDRESS / MAIL_FROM_NAME als Fallback wenn SMTP_FROM_* leer ist
        $origSmtpAddr = getenv('SMTP_FROM_ADDRESS');
        $origSmtpName = getenv('SMTP_FROM_NAME');
        $origMailAddr = getenv('MAIL_FROM_ADDRESS');
        $origMailName = getenv('MAIL_FROM_NAME');
        $origEnvBackup = $_ENV;

        try {
            putenv('SMTP_FROM_ADDRESS=');
            putenv('SMTP_FROM_NAME=');
            putenv('MAIL_FROM_ADDRESS=helpdesk@example.org');
            putenv('MAIL_FROM_NAME=Example Helpdesk');
            unset($_ENV['SMTP_FROM_ADDRESS'], $_ENV['SMTP_FROM_NAME']);
            $_ENV['MAIL_FROM_ADDRESS'] = 'helpdesk@example.org';
            $_ENV['MAIL_FROM_NAME'] = 'Example Helpdesk';

            $fallbackSender = SmtpQueueService::resolveEnvFromSender();
            $this->assertEquals('helpdesk@example.org', $fallbackSender['address'], 'L09: MAIL_FROM_ADDRESS wird als Fallback herangezogen');
            $this->assertEquals('Example Helpdesk', $fallbackSender['name'], 'L09: MAIL_FROM_NAME wird als Fallback herangezogen');

            // Explizites SMTP_FROM_* hat weiterhin Vorrang
            putenv('SMTP_FROM_ADDRESS=override@example.org');
            putenv('SMTP_FROM_NAME=SMTP Override');
            $_ENV['SMTP_FROM_ADDRESS'] = 'override@example.org';
            $_ENV['SMTP_FROM_NAME'] = 'SMTP Override';

            $overrideSender = SmtpQueueService::resolveEnvFromSender();
            $this->assertEquals('override@example.org', $overrideSender['address'], 'L09: SMTP_FROM_ADDRESS hat Vorrang vor MAIL_FROM_ADDRESS');
            $this->assertEquals('SMTP Override', $overrideSender['name'], 'L09: SMTP_FROM_NAME hat Vorrang vor MAIL_FROM_NAME');
        } finally {
            $restoreEnv = static function (string $key, string|false $val): void {
                if ($val === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$val}");
                }
            };
            $restoreEnv('SMTP_FROM_ADDRESS', $origSmtpAddr);
            $restoreEnv('SMTP_FROM_NAME', $origSmtpName);
            $restoreEnv('MAIL_FROM_ADDRESS', $origMailAddr);
            $restoreEnv('MAIL_FROM_NAME', $origMailName);
            $_ENV = $origEnvBackup;
        }
    }

    // =========================================================================
    // SA-AUD-L10: Audit-IP, Rate-Limits, Auth-Oracles, Webhook-Truncation & Views/JS
    // =========================================================================

    private function testL10AuditIpRateLimitOraclesWebhookTruncationAndViews(): void
    {
        // Keine rohen REMOTE_ADDR-Zugriffe mehr in MailAdministrationController / MailMonitorApiController
        foreach ([
            'app/Controllers/Admin/MailAdministrationController.php',
            'app/Controllers/Api/MailMonitorApiController.php',
        ] as $rel) {
            $src = $this->readProjectFile($rel);
            $this->assertTrue(!str_contains($src, "['REMOTE_ADDR']"), "L10: {$rel} nutzt \$request->ip() statt rohem REMOTE_ADDR");
            $this->assertTrue(str_contains($src, '$request->ip()'), "L10: {$rel} ruft \$request->ip() auf");
        }

        // Rate-Limiter auf OidcSecurityController::testConnection() & DemoApiController::reset()
        $oidcCtrlSrc = $this->readProjectFile('app/Controllers/Admin/OidcSecurityController.php');
        $this->assertTrue(str_contains($oidcCtrlSrc, "RateLimiter::attempt('admin_oidc_test'"), 'L10: OidcSecurityController::testConnection() nutzt RateLimiter');
        $demoCtrlSrc = $this->readProjectFile('app/Controllers/Api/DemoApiController.php');
        $this->assertTrue(str_contains($demoCtrlSrc, "RateLimiter::attempt('api_demo_reset'"), 'L10: DemoApiController::reset() nutzt RateLimiter');

        // CMDB Discovery API-Key: Einheitlicher 401 für unbekannten vs. inaktiven Schlüssel
        $dummyPdo = $this->createDummyPdo();
        $now = new DateTimeImmutable('2026-06-01T12:00:00Z');
        $inactiveRaw = 'sa_disc_inactive_key_1234567890';
        $inactiveModel = new CmdbApiKey(
            id:              10,
            name:            'Deactivated Scanner',
            apiKeyHash:      hash('sha256', $inactiveRaw),
            allowedCiTypes:  null,
            isActive:        false,
            lastUsedAt:      null,
            createdAt:       $now,
        );
        $cmdbKeyRepo = new class ($dummyPdo, $inactiveModel) extends CmdbApiKeyRepository {
            public function __construct(PDO $pdo, private CmdbApiKey $inactive)
            {
                parent::__construct($pdo);
            }
            public function findByKeyHash(string $keyHash): ?CmdbApiKey
            {
                return hash_equals($this->inactive->apiKeyHash, $keyHash) ? $this->inactive : null;
            }
            public function updateLastUsed(int $id, DateTimeImmutable $nowUtc): void {}
        };
        $cmdbSvc = new CmdbDiscoveryService(
            pdo:              $dummyPdo,
            cmdbRepository:   new CmdbRepository($dummyPdo),
            apiKeyRepository: $cmdbKeyRepo,
            auditLogger:      new AuditLoggerService(new AuditLogRepository($dummyPdo), $this->fixedClock($now)),
            clock:            $this->fixedClock($now),
        );

        $errUnknown = $this->captureException(static fn() => $cmdbSvc->authenticateApiKey('sa_disc_completely_unknown'));
        $errInactive = $this->captureException(static fn() => $cmdbSvc->authenticateApiKey($inactiveRaw));
        $this->assertTrue($errUnknown instanceof AuthorizationException && $errInactive instanceof AuthorizationException, 'L10: CMDB wirft AuthorizationException');
        $this->assertEquals(401, $errUnknown->getCode(), 'L10: Unbekannter CMDB-Key liefert HTTP 401');
        $this->assertEquals(401, $errInactive->getCode(), 'L10: Inaktiver CMDB-Key liefert ebenfalls HTTP 401 (kein 403-Orakel)');
        $this->assertEquals($errUnknown->getMessage(), $errInactive->getMessage(), 'L10: Identische CMDB-Fehlermeldung gegen Key-Orakel');

        // SCIM Bearer-Token: Einheitlicher 401 für unbekanntes, abgelaufenes und widerrufenes Token
        $expiredRaw = 'sa_scim_expired_token_12345';
        $revokedRaw = 'sa_scim_revoked_token_12345';
        $expiredToken = new ScimApiToken(
            id:              1,
            name:            'Expired',
            tokenHash:       hash('sha256', $expiredRaw),
            tokenPrefix:     'sa_scim_',
            isActive:        true,
            expiresAt:       $now->modify('-1 hour'),
            lastUsedAt:      null,
            createdByUserId: 1,
            createdAt:       $now->modify('-2 days'),
            updatedAt:       $now->modify('-2 days'),
        );
        $revokedToken = new ScimApiToken(
            id:              2,
            name:            'Revoked',
            tokenHash:       hash('sha256', $revokedRaw),
            tokenPrefix:     'sa_scim_',
            isActive:        false,
            expiresAt:       $now->modify('+30 days'),
            lastUsedAt:      null,
            createdByUserId: 1,
            createdAt:       $now->modify('-2 days'),
            updatedAt:       $now->modify('-2 days'),
        );
        $scimTokenRepo = new class ($dummyPdo, $expiredToken, $revokedToken) extends ScimTokenRepository {
            public function __construct(PDO $pdo, private ScimApiToken $exp, private ScimApiToken $rev)
            {
                parent::__construct($pdo);
            }
            public function findByTokenHash(string $hash): ?ScimApiToken
            {
                if (hash_equals($this->exp->tokenHash, $hash)) {
                    return $this->exp;
                }
                if (hash_equals($this->rev->tokenHash, $hash)) {
                    return $this->rev;
                }
                return null;
            }
            public function recordUsage(int $id, DateTimeImmutable $now): void {}
        };
        $enabledModSvc = new class ($dummyPdo) extends ModuleManagementService {
            public function isEnabled(SystemModule|string $module): bool
            {
                return true;
            }
        };
        $scimSvc = new ScimProvisioningService(
            pdo:                   $dummyPdo,
            scimTokenRepository:   $scimTokenRepo,
            scimMappingRepository: new ScimMappingRepository($dummyPdo),
            userRepository:        new UserRepository($dummyPdo),
            roleRepository:        new RoleRepository($dummyPdo),
            auditLogger:           new AuditLoggerService(new AuditLogRepository($dummyPdo), $this->fixedClock($now)),
            moduleService:         $enabledModSvc,
            clock:                 $this->fixedClock($now),
        );

        $scimUnknown = $this->captureException(static fn() => $scimSvc->authenticateBearer('Bearer unknown_token_xyz'));
        $scimExpired = $this->captureException(static fn() => $scimSvc->authenticateBearer('Bearer ' . $expiredRaw));
        $scimRevoked = $this->captureException(static fn() => $scimSvc->authenticateBearer('Bearer ' . $revokedRaw));
        $this->assertTrue($scimUnknown instanceof ScimException && $scimExpired instanceof ScimException && $scimRevoked instanceof ScimException, 'L10: SCIM wirft ScimException');
        $this->assertEquals(401, $scimUnknown->getCode(), 'L10: SCIM unbekanntes Token -> 401');
        $this->assertEquals(401, $scimExpired->getCode(), 'L10: SCIM abgelaufenes Token -> 401');
        $this->assertEquals(401, $scimRevoked->getCode(), 'L10: SCIM widerrufenes Token -> 401');
        $this->assertEquals($scimUnknown->getMessage(), $scimExpired->getMessage(), 'L10: SCIM abgelaufenes Token hat identische Meldung');
        $this->assertEquals($scimUnknown->getMessage(), $scimRevoked->getMessage(), 'L10: SCIM widerrufenes Token hat identische Meldung');

        // WebhookQueueService::testSubscription() kappt Antwort-Body auf 4 KiB
        $sub = new WebhookSubscription(
            id:                    42,
            name:                  'Test Hook',
            targetUrl:             'https://hooks.example.org/test',
            httpMethod:            'POST',
            secretToken:           'test-secret',
            subscribedEvents:      ['ticket.created'],
            filterServiceCenterId: null,
            payloadFormat:         WebhookPayloadFormat::GENERIC_JSON,
            isActive:              true,
            createdAt:             $now,
        );
        $webhookRepo = new class ($dummyPdo, $sub) extends WebhookRepository {
            public function __construct(PDO $pdo, private WebhookSubscription $sub)
            {
                parent::__construct($pdo);
            }
            public function findSubscriptionById(int $id): ?WebhookSubscription
            {
                return $id === $this->sub->id ? $this->sub : null;
            }
        };
        $webhookSvc = new WebhookQueueService(
            webhookRepository: $webhookRepo,
            clock:             $this->fixedClock($now),
        );
        $testRes = $webhookSvc->testSubscription(
            subscriptionId:  42,
            actorUserId:     1,
            customTransport: static fn(): array => ['http_code' => 200, 'response' => str_repeat('X', 8192)],
        );
        $this->assertTrue($testRes['success'] === true, 'L10: Webhook-Testlauf erfolgreich');
        $this->assertTrue(strlen($testRes['response']) <= 4120 && str_ends_with($testRes['response'], '[truncated]'), 'L10: Webhook-Testantwort auf 4 KiB gekappt');

        // WebhookController::test() gibt bei 500 kein rohes $e->getMessage() zurück
        $webhookCtrlSrc = $this->readProjectFile('app/Controllers/Admin/WebhookController.php');
        $this->assertTrue(
            str_contains($webhookCtrlSrc, "Response::jsonError(Translator::trans('errors.http.500_message'), 500);")
            && !str_contains($webhookCtrlSrc, 'Response::jsonError($e->getMessage(), 500)'),
            'L10: WebhookController::test() leakt im 500-Zweig kein $e->getMessage()'
        );

        // View-Escaping & JS URL-Validierung
        $ticketViewSrc = $this->readProjectFile('views/tickets/show.php');
        $this->assertTrue(
            str_contains($ticketViewSrc, "e(__('tickets.show.sla_exempt_compact_badge'))"),
            'L10: views/tickets/show.php escaped sla_exempt_compact_badge via e(...)'
        );
        $procJsSrc = $this->readProjectFile('public/assets/js/modules/procurement.js');
        $this->assertTrue(
            str_contains($procJsSrc, 'buildSafeInternalUrl(json.attachment.download_url)') && str_contains($procJsSrc, "chip.rel = 'noopener noreferrer'"),
            'L10: procurement.js validiert download_url via buildSafeInternalUrl() und setzt noopener noreferrer'
        );
        $routingJsSrc = $this->readProjectFile('public/assets/js/modules/admin_service_routing.js');
        $this->assertTrue(
            str_contains($routingJsSrc, 'buildSafeInternalUrl(center.mailProfileUrl)'),
            'L10: admin_service_routing.js validiert mailProfileUrl via buildSafeInternalUrl()'
        );
        $sysLogsJsSrc = $this->readProjectFile('public/assets/js/modules/system_logs.js');
        $this->assertTrue(
            str_contains($sysLogsJsSrc, "buildSafeInternalUrl(root.getAttribute('data-download-url'))")
            && str_contains($sysLogsJsSrc, 'downloadFullBtn.href = safeFullDownloadUrl;')
            && str_contains($sysLogsJsSrc, 'downloadFilteredBtn.href = safeFilteredDownloadUrl;'),
            'L10: system_logs.js validiert data-*-url-Attribute und Download-hrefs via buildSafeInternalUrl()'
        );
    }

    // =========================================================================
    // CI-Regressions-Guardrails in bin/verify_docs.php (Check #12b-6)
    // =========================================================================

    private function testCiRegressionGuardsPresent(): void
    {
        $verifySrc = $this->readProjectFile('bin/verify_docs.php');
        $this->assertTrue(str_contains($verifySrc, 'DatabaseConnection::isRealConnection()'), 'CI-Guard: PDO-Subklassen-Guard (SA-AUD-H01) vorhanden');
        $this->assertTrue(str_contains($verifySrc, 'CURLOPT_PROXY') && str_contains($verifySrc, 'CURLOPT_NOPROXY'), 'CI-Guard: cURL Proxy-Guard (SA-AUD-H02) vorhanden');
        $this->assertTrue(str_contains($verifySrc, 'AppProcurementApiController.php'), 'CI-Guard: ValidationException-Import-Guard (SA-AUD-M06) vorhanden');
        $this->assertTrue(str_contains($verifySrc, 'storage/contract_attachments/*'), 'CI-Guard: .dockerignore Storage-Guard (SA-AUD-M14) vorhanden');
        $this->assertTrue(str_contains($verifySrc, 'resolveVisibleServiceCenterIdsForUser'), 'CI-Guard: Dead-Scope-Guard (SA-AUD-L05) vorhanden');
    }

    // =========================================================================
    // Hilfsmethoden
    // =========================================================================

    private function readProjectFile(string $relativePath): string
    {
        $full = $this->rootDir . '/' . ltrim($relativePath, '/');
        $this->assertTrue(is_file($full), "Datei existiert: {$relativePath}");
        return (string) file_get_contents($full);
    }

    private function createDummyPdo(): PDO
    {
        return new class extends PDO {
            public function __construct() {}
            public function inTransaction(): bool { return false; }
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function rollBack(): bool { return true; }
        };
    }

    private function fixedClock(?DateTimeImmutable $at = null): ClockInterface
    {
        $fixed = $at ?? new DateTimeImmutable('2026-06-01T12:00:00Z', new DateTimeZone('UTC'));
        return new class ($fixed) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    private function removeDirRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDirRecursive($path);
            }
        }
        @rmdir($dir);
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertEquals(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion fehlgeschlagen (%s): erwartet %s, erhalten %s',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    /**
     * @param class-string<Throwable> $expectedClass
     */
    private function assertThrows(callable $fn, string $expectedClass, string $message): void
    {
        $this->assertions++;
        try {
            $fn();
        } catch (Throwable $e) {
            if ($e instanceof $expectedClass) {
                return;
            }
            throw new RuntimeException(sprintf(
                'Assertion fehlgeschlagen (%s): erwartet %s, erhalten %s (%s)',
                $message,
                $expectedClass,
                get_class($e),
                $e->getMessage()
            ));
        }
        throw new RuntimeException("Assertion fehlgeschlagen ({$message}): erwartete Exception {$expectedClass} wurde nicht geworfen");
    }

    private function captureException(callable $fn): ?Throwable
    {
        try {
            $fn();
            return null;
        } catch (Throwable $e) {
            return $e;
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new SecurityAuditV161Phase3Test())->runAll();
}
