<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\DemoMode;
use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleFormatter;
use App\Core\LocaleRegistry;
use App\Core\Request;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\KpiDashboardDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\SlaMetricsDto;
use App\DTOs\UpdateLocalizationSettingsDto;
use App\DTOs\UpdateUserLocaleDto;
use App\Enums\AiTask;
use App\Enums\ExportFormat;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\ReportType;
use App\Enums\SlaStatus;
use App\Enums\SystemEmailTemplate;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\KbArticle;
use App\Models\ServiceCatalogItem;
use App\Models\SlaPause;
use App\Repositories\AuditLogRepository;
use App\Repositories\EmailNotificationTemplateRepository;
use App\Repositories\UserRepository;
use App\Services\AiConfigurationService;
use App\Services\BareMetalSetupService;
use App\Services\GlobalSearchService;
use App\Services\LocaleService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Unit-Tests für Translator, ICU-Pluralisierung, Fallback-Kette, LocaleContext,
 * LocaleFormatter, LocaleService (Hybrid-Auflösung, Audit-Trail, Demo-/Revisor-Schutz),
 * NavigationService-i18n und sprachfähige E-Mail-Scope-Keys (F-074).
 */
final class LocaleAndTranslatorTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        LocaleRegistry::setBaseDir(dirname(__DIR__, 2) . '/lang');
        LocaleContext::reset();

        $this->testTranslatorInterpolationIcuAndContextIsolation();
        $this->testMultiStepFallbackChainForCommunityLanguage();
        $this->testLocaleFormatterDeAndEnConventions();
        $this->testAcceptLanguageParser();
        $this->testLocaleServicePersistenceAuditAndResolution();
        $this->testNavigationAndEmailScopeKeys();
        $this->testMilestone2PortalTicketKbAndJsDomains();
        $this->testMilestone3SpecializedModulesI18n();
        $this->testMilestone4AdminEmailsPdfAiAndGoLive();
        $this->testRbacPermissionDescriptionsLocalizationParity();

        LocaleRegistry::setBaseDir(dirname(__DIR__, 2) . '/lang');
        LocaleContext::reset();

        echo "[OK] LocaleAndTranslatorTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testTranslatorInterpolationIcuAndContextIsolation(): void
    {
        LocaleContext::set('de');
        $this->assertSame('Speichern', __('common.save'), 'DE Basis-Key');
        $this->assertSame('Save', __('common.save', [], 'en'), 'EN expliziter Override');
        $this->assertSame('Benutzerkonto: Max', __('common.topbar.account_title', ['name' => 'Max'], 'de'), 'DE Platzhalter');
        $this->assertSame('Account: Jane', __('common.topbar.account_title', ['name' => 'Jane'], 'en'), 'EN Platzhalter');

        // ICU Pluralisierung via ext-intl MessageFormatter
        $this->assertSame('1 Sprache aktiv', __('common.localization_admin.active_badge', ['count' => 1], 'de'), 'DE ICU Singular');
        $this->assertSame('2 Sprachen aktiv', __('common.localization_admin.active_badge', ['count' => 2], 'de'), 'DE ICU Plural');
        $this->assertSame('1 language active', __('common.localization_admin.active_badge', ['count' => 1], 'en'), 'EN ICU Singular');
        $this->assertSame('3 languages active', __('common.localization_admin.active_badge', ['count' => 3], 'en'), 'EN ICU Plural');

        // Fehlender Key wirft keine Exception, sondern gibt Key zurück
        $this->assertSame('common.nonexistent.key', __('common.nonexistent.key'), 'Fehlender Key degradiert sicher');
        $this->assertSame('&lt;b&gt;Test&lt;/b&gt;', _e('common.topbar.account_title', ['name' => '<b>Test</b>'], 'en') === 'Account: &lt;b&gt;Test&lt;/b&gt;' ? '&lt;b&gt;Test&lt;/b&gt;' : 'FAIL', '_e() escapet HTML sicher');

        // runWithLocale stellt vorherige Sprache garantiert wieder her (auch bei Exception)
        LocaleContext::set('de');
        $inside = LocaleContext::runWithLocale('en', static fn(): string => TicketStatus::IN_PROGRESS->label());
        $this->assertSame('In Progress', $inside, 'runWithLocale rendert Enum auf Englisch');
        $this->assertSame('de', LocaleContext::current(), 'runWithLocale stellt de wieder her');

        try {
            LocaleContext::runWithLocale('en', static function (): never {
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
            // erwartet
        }
        $this->assertSame('de', LocaleContext::current(), 'runWithLocale stellt de auch nach Exception wieder her');
    }

    private function testMultiStepFallbackChainForCommunityLanguage(): void
    {
        $tmpDir = sys_get_temp_dir() . '/serviceanker_i18n_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/de', 0775, true);
        mkdir($tmpDir . '/en', 0775, true);
        mkdir($tmpDir . '/fr', 0775, true);

        try {
            file_put_contents($tmpDir . '/de/manifest.php', "<?php return ['code'=>'de','native_name'=>'Deutsch','english_name'=>'German','direction'=>'ltr','intl_locale'=>'de_DE','date_format'=>'d.m.Y','datetime_format'=>'d.m.Y H:i','datetime_seconds_format'=>'d.m.Y H:i:s','time_format'=>'H:i','fallback_chain'=>[],'strict'=>true];");
            file_put_contents($tmpDir . '/en/manifest.php', "<?php return ['code'=>'en','native_name'=>'English','english_name'=>'English','direction'=>'ltr','intl_locale'=>'en_US','date_format'=>'Y-m-d','datetime_format'=>'Y-m-d H:i','datetime_seconds_format'=>'Y-m-d H:i:s','time_format'=>'H:i','fallback_chain'=>['de'],'strict'=>true];");
            file_put_contents($tmpDir . '/fr/manifest.php', "<?php return ['code'=>'fr','native_name'=>'Français','english_name'=>'French','direction'=>'ltr','intl_locale'=>'fr_FR','date_format'=>'d/m/Y','datetime_format'=>'d/m/Y H:i','datetime_seconds_format'=>'d/m/Y H:i:s','time_format'=>'H:i','fallback_chain'=>['en','de'],'strict'=>false];");

            file_put_contents($tmpDir . '/de/common.php', "<?php return ['a'=>'DE A','b'=>'DE B','c'=>'DE C'];");
            file_put_contents($tmpDir . '/en/common.php', "<?php return ['a'=>'EN A','b'=>'EN B'];");
            file_put_contents($tmpDir . '/fr/common.php', "<?php return ['a'=>'FR A'];");

            LocaleRegistry::setBaseDir($tmpDir);

            $this->assertSame(['fr', 'en', 'de'], LocaleRegistry::resolveFallbackChain('fr'), 'Fallback-Kette fr -> en -> de');
            $this->assertSame('FR A', Translator::trans('common.a', [], 'fr'), 'Direkter Treffer in fr');
            $this->assertSame('EN B', Translator::trans('common.b', [], 'fr'), 'Fallback fr -> en');
            $this->assertSame('DE C', Translator::trans('common.c', [], 'fr'), 'Fallback fr -> en -> de');

            $merged = Translator::resolveDomainPayload('common', 'fr');
            $this->assertSame(['a' => 'FR A', 'b' => 'EN B', 'c' => 'DE C'], $merged, 'Merged Domain-Payload folgt Fallback-Kette');
        } finally {
            foreach (['de', 'en', 'fr'] as $sub) {
                @unlink($tmpDir . '/' . $sub . '/manifest.php');
                @unlink($tmpDir . '/' . $sub . '/common.php');
                @rmdir($tmpDir . '/' . $sub);
            }
            @rmdir($tmpDir);
            LocaleRegistry::setBaseDir(dirname(__DIR__, 2) . '/lang');
        }
    }

    private function testLocaleFormatterDeAndEnConventions(): void
    {
        $utc = new DateTimeImmutable('2026-01-15 12:30:45', new DateTimeZone('UTC'));

        $this->assertSame('15.01.2026', LocaleFormatter::formatDate($utc, '', 'de'), 'DE Datum');
        $this->assertSame('2026-01-15', LocaleFormatter::formatDate($utc, '', 'en'), 'EN ISO-Datum');
        $this->assertSame('15.01.2026 13:30', LocaleFormatter::formatDateTime($utc, false, '', 'de'), 'DE Datum+Zeit');
        $this->assertSame('2026-01-15 13:30', LocaleFormatter::formatDateTime($utc, false, '', 'en'), 'EN 24h Datum+Zeit');
        $this->assertSame('2026-01-15 13:30:45', LocaleFormatter::formatLocal($utc, null, '', 'en'), 'formatLocal Standardformat EN');
        $this->assertSame('1.234,56', LocaleFormatter::formatNumber(1234.56, 2, 'de'), 'DE Zahlenformat');
        $this->assertSame('1,234.56', LocaleFormatter::formatNumber(1234.56, 2, 'en'), 'EN Zahlenformat');
    }

    private function testAcceptLanguageParser(): void
    {
        $this->assertSame('en', LocaleService::detectFromAcceptLanguage('en-GB,en;q=0.9,de;q=0.8', ['de', 'en']), 'en-GB -> en');
        $this->assertSame('de', LocaleService::detectFromAcceptLanguage('fr-FR,fr;q=0.9,de-AT;q=0.7', ['de', 'en']), 'de-AT -> de');
        $this->assertSame('en', LocaleService::detectFromAcceptLanguage('de;q=0.5,en-US;q=0.9', ['de', 'en']), 'Gewichtung q=0.9 vor q=0.5');
        $this->assertSame(null, LocaleService::detectFromAcceptLanguage('ja-JP,zh;q=0.8', ['de', 'en']), 'Kein Treffer -> null');
        $this->assertSame(null, LocaleService::detectFromAcceptLanguage('en;q=0', ['de', 'en']), 'q=0 ausgeschlossen');
    }

    private function testLocaleServicePersistenceAuditAndResolution(): void
    {
        /** @var \ArrayObject<string, string> $settingsStore */
        $settingsStore = new \ArrayObject();
        /** @var \ArrayObject<int, ?string> $userLocales */
        $userLocales = new \ArrayObject([10 => null]);
        /** @var \ArrayObject<int, \App\DTOs\RecordAuditLogDto> $audits */
        $audits = new \ArrayObject();

        $pdo = new class ($settingsStore) extends PDO {
            private bool $inTx = false;

            /**
             * @param \ArrayObject<string, string> $settingsStore
             */
            public function __construct(private \ArrayObject $settingsStore) {}

            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                $rows = [];
                foreach ($this->settingsStore as $k => $v) {
                    $rows[] = ['setting_key' => $k, 'setting_value' => $v];
                }
                return new class ($rows) extends \PDOStatement {
                    private int $idx = 0;
                    /** @param list<array<string, string>> $rows */
                    public function __construct(private array $rows) {}
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return $this->rows[$this->idx++] ?? false;
                    }
                };
            }

            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                return new class ($query, $this->settingsStore) extends \PDOStatement {
                    private mixed $lastResult = 0;
                    /** @param \ArrayObject<string, string> $store */
                    public function __construct(private string $sql, private \ArrayObject $store) {}
                    public function execute(?array $params = null): bool
                    {
                        $params = $params ?? [];
                        if (str_contains($this->sql, 'SELECT COUNT(*)')) {
                            $k = (string) ($params[':key'] ?? '');
                            $this->lastResult = isset($this->store[$k]) ? 1 : 0;
                        } elseif (str_contains($this->sql, 'UPDATE') || str_contains($this->sql, 'INSERT')) {
                            $k = (string) ($params[':key'] ?? '');
                            $v = (string) ($params[':val'] ?? '');
                            $this->store[$k] = $v;
                        }
                        return true;
                    }
                    public function fetchColumn(int $column = 0): mixed
                    {
                        return $this->lastResult;
                    }
                };
            }
        };

        $auditRepo = new class ($pdo, $audits) extends AuditLogRepository {
            /** @param \ArrayObject<int, \App\DTOs\RecordAuditLogDto> $audits */
            public function __construct(PDO $pdo, private \ArrayObject $audits) { parent::__construct($pdo); }
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->audits->append($dto);
                return $this->audits->count();
            }
        };

        $userRepo = new class ($pdo, $userLocales) extends UserRepository {
            /** @param \ArrayObject<int, ?string> $userLocales */
            public function __construct(PDO $pdo, private \ArrayObject $userLocales) { parent::__construct($pdo); }
            public function findLocaleById(int $userId): ?string
            {
                return $this->userLocales[$userId] ?? null;
            }
            public function updateLocale(int $userId, ?string $locale, ?DateTimeImmutable $nowUtc = null): void
            {
                $this->userLocales[$userId] = $locale;
            }
        };

        $fixedClock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-05-01 10:00:00', new DateTimeZone('UTC'));
            }
        };

        $service = new LocaleService(
            pdo:                $pdo,
            auditLogRepository: $auditRepo,
            userRepository:     $userRepo,
            clock:              $fixedClock,
        );

        // Standardzustand ohne DB-Werte ab M4-Go-Live: 'de' und 'en' sind aktiviert
        $initial = $service->getSettings();
        $this->assertSame('de', $initial->defaultLocale, 'Initialer Standard ist de');
        $this->assertSame(['de', 'en'], $initial->enabledLocales, 'Initial sind de und en ab M4-Go-Live aktiviert');

        // Admin aktiviert de + en + Browser-Erkennung
        $updated = $service->updateSettings(new UpdateLocalizationSettingsDto(
            defaultLocale:       'de',
            enabledLocales:      ['de', 'en'],
            detectBrowserLocale: true,
            actorUserId:         1,
            ipAddress:           '127.0.0.1',
            userAgent:           'PHPUnit',
        ));
        $this->assertSame(['de', 'en'], $updated->enabledLocales, 'de und en aktiviert');
        $this->assertTrue($updated->detectBrowserLocale, 'Browser-Erkennung aktiviert');

        $auditCount = 0;
        foreach ($audits as $a) {
            if ($a->action === 'localization_updated') {
                $auditCount++;
            }
        }
        $this->assertSame(1, $auditCount, 'Admin-Änderung erzeugt Audit-Log');

        // Benutzer wechselt auf Englisch -> DB-Persistenz + Audit-Log
        $service->updateUserLocale(new UpdateUserLocaleDto(
            userId:      10,
            locale:      'en',
            actorUserId: 10,
            ipAddress:   '127.0.0.1',
            userAgent:   'Browser',
        ), 'agent');

        $this->assertSame('en', $userLocales[10], 'users.locale wurde auf en gespeichert');

        $userAuditCount = 0;
        foreach ($audits as $a) {
            if ($a->action === 'locale_updated' && $a->entityId === 10) {
                $userAuditCount++;
            }
        }
        $this->assertSame(1, $userAuditCount, 'Benutzer-Sprachwechsel erzeugt Audit-Log');

        // Revisor schreibt nicht in DB
        $service->updateUserLocale(new UpdateUserLocaleDto(
            userId:      10,
            locale:      'de',
            actorUserId: 10,
            ipAddress:   '127.0.0.1',
            userAgent:   'Browser',
        ), 'revisor');
        $this->assertSame('en', $userLocales[10], 'Revisor mutiert users.locale nicht in der DB');

        // Ungültige / nicht aktivierte Sprache wird abgelehnt
        $rejected = false;
        try {
            $service->updateUserLocale(new UpdateUserLocaleDto(10, 'fr', 10, '127.0.0.1', 'Browser'), 'agent');
        } catch (ValidationException) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'Nicht aktivierte Sprache wird mit ValidationException abgewiesen');

        // Auflösungskette testen (Gast via Accept-Language, Gast via Cookie, Auth-Benutzer via DB)
        $prevServer = $_SERVER;
        $prevCookie = $_COOKIE;
        try {
            Session::remove(LocaleService::SESSION_KEY);
            Session::remove('user');
            $_COOKIE = [];
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US,en;q=0.9';
            $guestReq = new Request();
            $this->assertSame('en', $service->resolveRequestLocale($guestReq, null), 'Gast erkennt en aus Accept-Language');

            $_COOKIE[LocaleService::COOKIE_NAME] = 'de';
            $this->assertSame('de', $service->resolveRequestLocale($guestReq, null), 'Gast-Cookie schlägt Accept-Language');

            $this->assertSame('en', $service->resolveRequestLocale($guestReq, 10), 'Authentifizierter Benutzer nutzt users.locale=en');
        } finally {
            $_SERVER = $prevServer;
            $_COOKIE = $prevCookie;
        }

        // Abdeckungsstatistik
        $stats = $service->getLocaleCoverageStats();
        $this->assertSame(100, $stats['de']['coveragePercent'], 'de 100% Abdeckung');
        $this->assertSame(100, $stats['en']['coveragePercent'], 'en 100% Abdeckung');
    }

    private function testNavigationAndEmailScopeKeys(): void
    {
        // Sprachfähige E-Mail-Scope-Keys (F-068 / F-074)
        $this->assertSame(
            'global:ticket.created:de',
            EmailNotificationTemplateRepository::buildScopeKey(SystemEmailTemplate::TICKET_CREATED, null),
            'Globaler Scope-Key Standard de'
        );
        $this->assertSame(
            'sc:4:ticket.created:en',
            EmailNotificationTemplateRepository::buildScopeKey(SystemEmailTemplate::TICKET_CREATED, 4, 'en'),
            'SC-Scope-Key en'
        );

        // NavigationService reagiert live auf LocaleContext
        $navService = new NavigationService(
            moduleService:       new ModuleManagementService(),
            permissionChecker:   static fn(string $p): bool => true,
            mimResponderChecker: static fn(int $id): bool => false,
        );
        $ctx = new NavigationContextDto('/', '', 'admin', 1);

        $deGroups = LocaleContext::runWithLocale('de', static fn(): array => $navService->buildForContext($ctx));
        $enGroups = LocaleContext::runWithLocale('en', static fn(): array => $navService->buildForContext($ctx));

        $this->assertSame('Übersicht', $deGroups[0]->title, 'Navigation Gruppe 0 auf Deutsch');
        $this->assertSame('Startseite', $deGroups[0]->items[0]->label, 'Navigation Startseite auf Deutsch');
        $this->assertSame('Overview', $enGroups[0]->title, 'Navigation Gruppe 0 auf Englisch');
        $this->assertSame('Home', $enGroups[0]->items[0]->label, 'Navigation Home auf Englisch');
    }

    private function testMilestone2PortalTicketKbAndJsDomains(): void
    {
        // 1. M2 Domain-Keys & ICU-Pluralisierung (portal, tickets, kb)
        $this->assertSame('Wie können wir dir heute helfen?', __('portal.dashboard.smart_search_title', [], 'de'), 'DE Dashboard Smart Search');
        $this->assertSame('How can we help you today?', __('portal.dashboard.smart_search_title', [], 'en'), 'EN Dashboard Smart Search');
        $this->assertSame('(1 Abonnent)', __('portal.status_page.subscribers_count', ['count' => 1], 'de'), 'DE Status Subscribers ICU Singular');
        $this->assertSame('(3 subscribers)', __('portal.status_page.subscribers_count', ['count' => 3], 'en'), 'EN Status Subscribers ICU Plural');
        $this->assertSame('All Systems Operational', __('portal.status_page.hero_operational', [], 'en'), 'EN Status Page Operational');

        $this->assertSame('1 Leistung', __('tickets.create_request.count_badge', ['count' => 1], 'de'), 'DE Catalog ICU Singular');
        $this->assertSame('4 Services', __('tickets.create_request.count_badge', ['count' => 4], 'en'), 'EN Catalog ICU Plural');
        $this->assertSame('Quick (1 step)', __('tickets.show.sticky_macro_steps', ['name' => 'Quick', 'count' => 1], 'en'), 'EN Macro ICU Singular');
        $this->assertSame('1 Aufruf', __('kb.show.meta_views', ['count' => 1], 'de'), 'DE KB Views ICU Singular');
        $this->assertSame('5 views', __('kb.show.meta_views', ['count' => 5], 'en'), 'EN KB Views ICU Plural');

        // 2. Lokalisierte SLA-Dauerformatierung (SlaMetricsDto & SlaPause)
        $slaMetrics = new SlaMetricsDto(
            status:                     SlaStatus::BREACHED,
            profile:                    null,
            elapsedBusinessSeconds:     8100, // 2h 15m
            remainingBusinessSeconds:   0,
            targetResolutionSeconds:    7200,
            consumedPercentage:         112.5,
            isPaused:                   false,
            isBreached:                 true,
            isWarning:                  false,
            firstResponseDueAt:         null,
            firstRespondedAt:           null,
            resolutionDueAt:            null,
            totalPausedBusinessSeconds: 900,
        );
        $this->assertSame('2 Std. 15 Min.', $slaMetrics->formattedElapsedBusinessTime('de'), 'DE SLA Elapsed');
        $this->assertSame('2 h 15 min', $slaMetrics->formattedElapsedBusinessTime('en'), 'EN SLA Elapsed');
        $this->assertSame('0 Min. (Überschritten)', $slaMetrics->formattedRemainingBusinessTime('de'), 'DE SLA Remaining Breached');
        $this->assertSame('0 min (Breached)', $slaMetrics->formattedRemainingBusinessTime('en'), 'EN SLA Remaining Breached');

        $slaPause = new SlaPause(
            id:              1,
            ticketId:        10,
            pauseStatus:     TicketStatus::PENDING_CUSTOMER,
            reason:          null,
            startedAt:       new DateTimeImmutable('2026-01-15 10:00:00', new DateTimeZone('UTC')),
            endedAt:         new DateTimeImmutable('2026-01-15 10:05:30', new DateTimeZone('UTC')),
            netPausedSeconds: 330,
            createdByUserId: 1,
        );
        $this->assertSame('5 Min. (330 Sek.)', $slaPause->formattedNetDuration('de'), 'DE SLA Pause Duration');
        $this->assertSame('5 min (330 s)', $slaPause->formattedNetDuration('en'), 'EN SLA Pause Duration');

        // 3. DemoMode-Rollenbezeichnungen in DE & EN
        $deDemoRoles = LocaleContext::runWithLocale('de', static fn(): array => DemoMode::demoRoleAccounts());
        $enDemoRoles = LocaleContext::runWithLocale('en', static fn(): array => DemoMode::demoRoleAccounts());
        $this->assertSame('Melder (Requester)', $deDemoRoles['requester']['label'], 'DE Demo-Rolle Melder');
        $this->assertSame('Requester', $enDemoRoles['requester']['label'], 'EN Demo-Rolle Requester');
        $this->assertSame('IT Auditor (Read-Only)', $enDemoRoles['revisor']['label'], 'EN Demo-Rolle Revisor');

        // 4. GlobalSearchService lokalisiert Kategorienamen & Untertitel in DE vs. EN
        $searchPdo = new class extends PDO {
            public function __construct() {}
            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                return new class ($query) extends \PDOStatement {
                    public function __construct(private string $sql) {}
                    public function execute(?array $params = null): bool { return true; }
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        if (str_contains($this->sql, 'FROM kb_articles')) {
                            return [['id' => 11, 'title' => 'VPN Guide', 'category' => 'Netzwerk']];
                        }
                        if (str_contains($this->sql, 'FROM service_catalog_items')) {
                            return [['id' => 22, 'name' => 'VPN Access', 'category' => 'Network', 'description' => 'Remote VPN']];
                        }
                        if (str_contains($this->sql, 'FROM monitored_services')) {
                            return [['id' => 33, 'name' => 'VPN Gateway', 'description' => 'Core VPN', 'current_status' => 'operational', 'is_visible_public' => 1]];
                        }
                        return [];
                    }
                };
            }
        };
        $searchService = new GlobalSearchService($searchPdo);
        $deSearch = LocaleContext::runWithLocale('de', static fn() => $searchService->search('vpn', 1, 'admin', ['kb.view', 'ticket.create']));
        $enSearch = LocaleContext::runWithLocale('en', static fn() => $searchService->search('vpn', 1, 'admin', ['kb.view', 'ticket.create']));
        $this->assertTrue(isset($deSearch->resultsByCategory['Wissensdatenbank']), 'DE Spotlight Kategorie Wissensdatenbank');
        $this->assertTrue(isset($deSearch->resultsByCategory['Service-Katalog']), 'DE Spotlight Kategorie Service-Katalog');
        $this->assertTrue(isset($enSearch->resultsByCategory['Knowledge Base']), 'EN Spotlight Kategorie Knowledge Base');
        $this->assertTrue(isset($enSearch->resultsByCategory['Service Catalog']), 'EN Spotlight Kategorie Service Catalog');
        $this->assertTrue(isset($enSearch->resultsByCategory['System Status']), 'EN Spotlight Kategorie System Status');

        // 5. View-Rendering in EN (Service-Katalog & KB-Detailansicht inkl. ISO-Datum)
        $sampleItem = new ServiceCatalogItem(
            id: 5, slug: 'vpn', name: 'VPN Access', category: 'Network', description: 'Remote VPN',
            formSchema: [], defaultImpact: Impact::LOW, defaultUrgency: Urgency::MEDIUM,
            defaultPriority: Priority::P3_MEDIUM, requiresApproval: true, isActive: true,
            createdAt: new DateTimeImmutable('2026-01-15 12:00:00', new DateTimeZone('UTC')),
            updatedAt: new DateTimeImmutable('2026-01-15 12:00:00', new DateTimeZone('UTC')),
            templateType: TicketType::SERVICE_REQUEST, defaultTitlePrefix: 'VPN: ',
            defaultDescriptionTemplate: '', isPublic: true, sortOrder: 1, defaultServiceCenterId: null,
            keywords: 'vpn', isCsatEnabled: false,
        );
        $enCatalogHtml = LocaleContext::runWithLocale('en', static function () use ($sampleItem): string {
            $catalogItems = [$sampleItem];
            $activeItem = null;
            $urgencies = Urgency::cases();
            $serviceCenters = [];
            $categories = ['Network'];
            $searchQuery = '';
            $selectedCategory = '';
            ob_start();
            require dirname(__DIR__, 2) . '/views/tickets/create_request.php';
            return (string) ob_get_clean();
        });
        $this->assertTrue(str_contains($enCatalogHtml, 'Back to Overview'), 'EN Katalog rendert Back to Overview');
        $this->assertTrue(str_contains($enCatalogHtml, '1 Service'), 'EN Katalog rendert 1 Service');
        $this->assertTrue(str_contains($enCatalogHtml, 'Select'), 'EN Katalog rendert Select-Button');
        $this->assertTrue(!str_contains($enCatalogHtml, 'Approval') && !str_contains($enCatalogHtml, 'Workflow'), 'EN Katalog-Übersicht blendet Genehmigungs-/Workflow-Pille aus');

        $sampleArticle = new KbArticle(
            id: 7, slug: 'vpn-help', title: 'VPN Troubleshooting', category: 'Netzwerk & VPN',
            content: 'Check network.', solution: 'Reconnect VPN.', isPublic: true,
            authorId: 1, authorName: 'Support', viewCount: 12, helpfulCount: 4, keywords: 'vpn',
            createdAt: new DateTimeImmutable('2026-01-15 12:00:00', new DateTimeZone('UTC')),
            updatedAt: new DateTimeImmutable('2026-01-15 12:00:00', new DateTimeZone('UTC')),
        );
        $enKbHtml = LocaleContext::runWithLocale('en', static function () use ($sampleArticle): string {
            $article = $sampleArticle;
            ob_start();
            require dirname(__DIR__, 2) . '/views/kb/show.php';
            return (string) ob_get_clean();
        });
        $this->assertTrue(str_contains($enKbHtml, 'Was this article helpful?'), 'EN KB rendert Feedback-Frage');
        $this->assertTrue(str_contains($enKbHtml, '2026-01-15'), 'EN KB rendert ISO-Datum');
        $this->assertTrue(str_contains($enKbHtml, 'Network &amp; VPN'), 'EN KB übersetzt Standard-Kategorie');

        // 6. JS-Katalog enthält alle M2-Sektionen auf EN
        $enJsPayload = Translator::resolveDomainPayload('js', 'en');
        foreach (['topbar', 'csat', 'smart_search', 'deflection', 'catalog', 'tickets', 'ai', 'sidebar', 'searchable_select'] as $jsSection) {
            $this->assertTrue(isset($enJsPayload[$jsSection]) && is_array($enJsPayload[$jsSection]), "EN JS-Katalog enthält Sektion '{$jsSection}'");
        }
    }

    private function testMilestone3SpecializedModulesI18n(): void
    {
        // 1. M3 Domain-Keys & ICU-Pluralisierung (changes, problems, cmdb, irm, procurement, reports)
        $this->assertSame('Änderungen (Change Management) – ServiceAnker', __('changes.page_titles.index', [], 'de'), 'DE Changes Page-Title');
        $this->assertSame('Changes (Change Management) – ServiceAnker', __('changes.page_titles.index', [], 'en'), 'EN Changes Page-Title');
        $this->assertSame('1 Änderung', __('changes.index.count_badge', ['count' => 1], 'de'), 'DE Changes ICU Singular');
        $this->assertSame('3 Changes', __('changes.index.count_badge', ['count' => 3], 'en'), 'EN Changes ICU Plural');

        $this->assertSame('Problem Management & Root Cause Analysis – ServiceAnker', __('problems.page_titles.index', [], 'en'), 'EN Problems Page-Title');
        $this->assertSame(
            'War Room: MI-001 – Core Outage',
            __('problems.major_incidents.page_titles.war_room', ['number' => 'MI-001', 'title' => 'Core Outage'], 'en'),
            'EN War Room Page-Title mit Platzhaltern'
        );

        $this->assertSame('Inventar (CMDB) – ServiceAnker', __('cmdb.page_titles.index', [], 'de'), 'DE CMDB Page-Title');
        $this->assertSame('Inventory (CMDB) – ServiceAnker', __('cmdb.page_titles.index', [], 'en'), 'EN CMDB Page-Title');
        $this->assertSame(
            'AppSrv (CI-0001) – CMDB – ServiceAnker',
            __('cmdb.page_titles.show', ['name' => 'AppSrv', 'ci_number' => 'CI-0001'], 'en'),
            'EN CMDB Show Page-Title'
        );

        $this->assertSame('Organizational Positions – Identity & Rights Management', __('irm.page_titles.positions_index', [], 'en'), 'EN IRM Positions Page-Title');
        $this->assertSame('Recertification Campaigns (Access Reviews) – IRM', __('irm.page_titles.certification_index', [], 'en'), 'EN IRM Campaigns Page-Title');

        $this->assertSame('Applicant Intake Data & Departmental Questions', __('procurement.show.sidebar_intake_heading', [], 'en'), 'EN Procurement Sidebar Heading');
        $this->assertSame('Reviewer Cockpit (My Review Focus)', __('procurement.show.cockpit_title', [], 'en'), 'EN Procurement Cockpit Title');

        $this->assertSame('Metrics & Reports – ServiceAnker', __('reports.page_title', [], 'en'), 'EN Reports Page-Title');
        $this->assertSame('1 Protokolleintrag', __('reports.audit.toolbar.entries_count', ['count' => 1], 'de'), 'DE Audit Entries ICU Singular');
        $this->assertSame('5 log entries', __('reports.audit.toolbar.entries_count', ['count' => 5], 'en'), 'EN Audit Entries ICU Plural');
        $this->assertSame('1 Bewertung', __('reports.csat.toolbar.feedback_count', ['count' => 1], 'de'), 'DE CSAT Ratings ICU Singular');
        $this->assertSame('4 ratings', __('reports.csat.toolbar.feedback_count', ['count' => 4], 'en'), 'EN CSAT Ratings ICU Plural');

        // 2. View-Rendering in EN (Reports KPI Dashboard & Audit-Trail inkl. ISO-Timestamp & EN-Zahlen)
        $enReportsHtml = LocaleContext::runWithLocale('en', static function (): string {
            $kpis = new KpiDashboardDto(
                mttrHours: 4.2,
                mttrMinutes: 252,
                firstContactResolutionRatePercent: 64.0,
                slaComplianceRatePercent: 98.5,
                totalResolvedTickets: 120,
                totalBreachedTickets: 2,
                totalOpenBacklog: 12,
                backlogByPriority: ['p1_critical' => 1, 'p2_high' => 3, 'p3_medium' => 5, 'p4_low' => 3],
                backlogByStatus: ['open' => 12],
                volumeByType: ['incident' => 60, 'service_request' => 40, 'change' => 20],
                slaExemptTickets: 4,
                slaExemptPercentage: 3.3,
            );
            $reportTypes = ReportType::cases();
            $formats = ExportFormat::cases();
            ob_start();
            require dirname(__DIR__, 2) . '/views/reports/index.php';
            return (string) ob_get_clean();
        });
        $this->assertTrue(str_contains($enReportsHtml, 'Export report'), 'EN Reports rendert Export-Button');
        $this->assertTrue(str_contains($enReportsHtml, '98.5%'), 'EN Reports formatiert Dezimalzahl mit Punkt');
        $this->assertTrue(str_contains($enReportsHtml, 'SLA compliance'), 'EN Reports rendert SLA compliance');

        $enAuditHtml = LocaleContext::runWithLocale('en', static function (): string {
            $logs = [
                new AuditLog(
                    id: 42,
                    entityType: 'ticket',
                    entityId: 99,
                    action: 'status_changed',
                    actorUserId: 7,
                    oldValues: ['status' => 'open'],
                    newValues: ['status' => 'resolved'],
                    ipAddress: '10.0.0.5',
                    userAgent: 'TestAgent',
                    createdAt: new DateTimeImmutable('2026-01-15 12:30:45', new DateTimeZone('UTC')),
                    actorUsername: 'jdoe',
                    actorFullName: 'Jane Doe',
                ),
            ];
            $entityTypes = ['ticket'];
            $actions = ['status_changed'];
            $totalCount = 1;
            $filter = new AuditLogFilterDto(limit: 100);
            ob_start();
            require dirname(__DIR__, 2) . '/views/audit/index.php';
            return (string) ob_get_clean();
        });
        $this->assertTrue(str_contains($enAuditHtml, '1 log entry'), 'EN Audit rendert ICU Singular');
        $this->assertTrue(str_contains($enAuditHtml, '2026-01-15 13:30:45'), 'EN Audit rendert ISO-Zeitstempel mit Sekunden');
        $this->assertTrue(str_contains($enAuditHtml, 'IP hidden'), 'EN Audit rendert IP hidden');

        // 3. JS-Katalog enthält alle 6 neuen M3-Sektionen auf EN
        $enJsPayload = Translator::resolveDomainPayload('js', 'en');
        foreach (['major_incidents', 'cmdb', 'irm', 'procurement_email', 'procurement', 'blueprint_designer'] as $jsSection) {
            $this->assertTrue(isset($enJsPayload[$jsSection]) && is_array($enJsPayload[$jsSection]), "EN JS-Katalog enthält M3-Sektion '{$jsSection}'");
        }
        $this->assertSame('Unpin', $enJsPayload['major_incidents']['btn_unpin'] ?? null, 'EN JS major_incidents.btn_unpin');
        $this->assertSame('Visual Designer', $enJsPayload['blueprint_designer']['mode_visual'] ?? null, 'EN JS blueprint_designer.mode_visual');
    }

    private function testMilestone4AdminEmailsPdfAiAndGoLive(): void
    {
        // 1. Go-Live en: Manifest strict => true und alle M4-Domains in DE & EN vorhanden
        $enManifest = LocaleRegistry::get('en');
        $this->assertTrue($enManifest !== null && $enManifest->strict, 'en Manifest hat strict => true');

        foreach (['admin', 'admin_templates', 'admin_settings', 'emails', 'pdf', 'ai'] as $domain) {
            $deCatalog = LocaleRegistry::loadDomain('de', $domain);
            $enCatalog = LocaleRegistry::loadDomain('en', $domain);
            $this->assertTrue($deCatalog !== [], "DE Domain '{$domain}' ist nicht leer");
            $this->assertTrue($enCatalog !== [], "EN Domain '{$domain}' ist nicht leer");
        }

        // 2. Alle 34 System-E-Mail-Vorlagen lösen in DE & EN mit identischen Platzhaltern auf
        $templates = SystemEmailTemplate::cases();
        $this->assertSame(34, count($templates), '34 SystemEmailTemplate-Fälle vorhanden');
        foreach ($templates as $tpl) {
            $deSub = $tpl->defaultSubject('de');
            $enSub = $tpl->defaultSubject('en');
            $deBody = $tpl->defaultBody('de');
            $enBody = $tpl->defaultBody('en');

            $this->assertTrue($deSub !== '' && !str_starts_with($deSub, 'emails.'), "DE Betreff für {$tpl->value} aufgelöst");
            $this->assertTrue($enSub !== '' && !str_starts_with($enSub, 'emails.'), "EN Betreff für {$tpl->value} aufgelöst");
            $this->assertTrue($deBody !== '' && !str_starts_with($deBody, 'emails.'), "DE Textkörper für {$tpl->value} aufgelöst");
            $this->assertTrue($enBody !== '' && !str_starts_with($enBody, 'emails.'), "EN Textkörper für {$tpl->value} aufgelöst");

            preg_match_all('/\{[#\/]?[a-zA-Z0-9_]+\}/', $deSub . "\n" . $deBody, $mDe);
            preg_match_all('/\{[#\/]?[a-zA-Z0-9_]+\}/', $enSub . "\n" . $enBody, $mEn);
            $pDe = array_values(array_unique($mDe[0]));
            $pEn = array_values(array_unique($mEn[0]));
            sort($pDe);
            sort($pEn);
            $this->assertSame($pDe, $pEn, "Identische E-Mail-Platzhalter DE/EN für {$tpl->value}");
        }

        // 3. Alle 8 KI-Tasks unterstützen {{language}} und wechseln bei Legacy-Prompts sauber auf EN
        $aiTasks = AiTask::cases();
        $this->assertSame(8, count($aiTasks), '8 AiTask-Fälle vorhanden');
        foreach ($aiTasks as $task) {
            $this->assertTrue(in_array('{{language}}', $task->supportedVariables(), true), "{$task->value} unterstützt {{language}}");
            $dePrompt = AiConfigurationService::resolveEffectiveSystemPrompt($task->legacyDefaultSystemPrompt(), $task, 'de');
            $enPrompt = AiConfigurationService::resolveEffectiveSystemPrompt($task->legacyDefaultSystemPrompt(), $task, 'en');
            $this->assertTrue(!str_contains($dePrompt, '{{language}}'), "DE Prompt für {$task->value} ersetzt {{language}}");
            $this->assertTrue(!str_contains($enPrompt, '{{language}}'), "EN Prompt für {$task->value} ersetzt {{language}}");
            $this->assertTrue($dePrompt !== $enPrompt, "DE und EN Standard-Prompt für {$task->value} unterscheiden sich");
        }
        $customInterpolated = AiConfigurationService::resolveEffectiveSystemPrompt(
            'Custom prompt. Reply in {{language}}.',
            AiTask::TICKET_REPLY,
            'en'
        );
        $this->assertSame('Custom prompt. Reply in English.', $customInterpolated, 'Benutzerdefinierter KI-Prompt interpoliert {{language}}');

        // 4. BareMetalSetupService unterstützt sprachfähige Initialisierung (de/en)
        $setupService = new BareMetalSetupService(dirname(__DIR__, 2), 'en');
        $this->assertSame('en', $setupService->getAppLocale(), 'BareMetalSetupService akzeptiert appLocale=en');
        $setupService->setAppLocale('invalid_xx');
        $this->assertSame('de', $setupService->getAppLocale(), 'BareMetalSetupService fällt bei ungültiger Locale auf de zurück');

        // 5. JS-Katalog enthält alle 9 neuen M4-Sektionen auf EN
        $enJsPayload = Translator::resolveDomainPayload('js', 'en');
        foreach (['docs', 'ldap', 'admin_macros', 'admin_rbac', 'admin_mail', 'admin_integrations', 'admin_routing', 'admin_templates', 'admin_settings'] as $jsSection) {
            $this->assertTrue(isset($enJsPayload[$jsSection]) && is_array($enJsPayload[$jsSection]), "EN JS-Katalog enthält M4-Sektion '{$jsSection}'");
        }
        $this->assertSame('Copy', $enJsPayload['docs']['copy'] ?? null, 'EN JS docs.copy');
        $this->assertSame('WCAG AA passed', $enJsPayload['admin_settings']['wcag_aa_passed'] ?? null, 'EN JS admin_settings.wcag_aa_passed');
    }

    private function testRbacPermissionDescriptionsLocalizationParity(): void
    {
        $rootDir = dirname(__DIR__, 2);

        // 1. Model-Helper löst DE, EN und Custom-Fallback sauber auf
        $perm = new \App\Models\Permission(
            id: 1,
            slug: 'cmdb.external.resolve_conflicts',
            module: 'cmdb',
            description: 'DB-Fallback-Text',
            createdAt: new DateTimeImmutable('2026-01-01 00:00:00'),
        );
        $this->assertSame(
            'CMDB-Attributkonflikte einsehen und auflösen',
            $perm->localizedDescription('de'),
            'DE Permission::localizedDescription löst mehrstufigen Slug auf'
        );
        $this->assertSame(
            'View and resolve CMDB attribute conflicts',
            $perm->localizedDescription('en'),
            'EN Permission::localizedDescription löst mehrstufigen Slug auf'
        );

        $customPerm = new \App\Models\Permission(
            id: 999,
            slug: 'custom.plugin.action',
            module: 'custom',
            description: 'Eigene Plugin-Beschreibung aus DB',
            createdAt: new DateTimeImmutable('2026-01-01 00:00:00'),
        );
        $this->assertSame(
            'Eigene Plugin-Beschreibung aus DB',
            $customPerm->localizedDescription('en'),
            'Unbekannter Custom-Slug fällt deterministisch auf DB-Beschreibung zurück'
        );

        // 2. Alle 136 RBAC-Berechtigungen aus DatabaseSeeder besitzen nicht-leere DE- und EN-Übersetzungen
        $seeder = (string) file_get_contents($rootDir . '/database/seeds/DatabaseSeeder.php');
        $start  = strpos($seeder, '$permissions = [');
        $end    = strpos($seeder, 'if ($isEn) {', (int) $start);
        $this->assertTrue($start !== false && $end !== false, 'DatabaseSeeder enthält $permissions-Definition');
        preg_match_all("/'slug'\s*=>\s*'([^']+)'/", substr($seeder, (int) $start, (int) $end - (int) $start), $matches);
        $slugs = array_values(array_unique($matches[1]));
        $this->assertTrue(count($slugs) >= 136, 'Mindestens 136 RBAC-Berechtigungen im Seeder vorhanden');

        foreach ($slugs as $slug) {
            $key = 'roles_permissions.permissions.' . \App\Models\Permission::slugToTranslationKey($slug);
            $this->assertTrue(Translator::has($key, 'de'), "DE-Übersetzung vorhanden für Berechtigung '{$slug}'");
            $this->assertTrue(Translator::has($key, 'en'), "EN-Übersetzung vorhanden für Berechtigung '{$slug}'");
            $deText = Translator::trans($key, [], 'de');
            $enText = Translator::trans($key, [], 'en');
            $this->assertTrue($deText !== '' && $deText !== $key, "DE-Text für '{$slug}' ist nicht leer");
            $this->assertTrue($enText !== '' && $enText !== $key, "EN-Text für '{$slug}' ist nicht leer");
        }

        // 3. Alle drei RBAC-Views nutzen die lokalisierten Berechtigungsbeschreibungen
        $rolePermsView   = (string) file_get_contents($rootDir . '/views/admin/role_permissions.php');
        $dualControlView = (string) file_get_contents($rootDir . '/views/admin/role_dual_control.php');
        $rolesView       = (string) file_get_contents($rootDir . '/views/admin/roles.php');
        $this->assertTrue(str_contains($rolePermsView, '$perm->localizedDescription()'), 'role_permissions.php nutzt $perm->localizedDescription()');
        $this->assertTrue(str_contains($dualControlView, '$perm->localizedDescription()'), 'role_dual_control.php nutzt $perm->localizedDescription()');
        $this->assertTrue(str_contains($dualControlView, 'Permission::translateDescription('), 'role_dual_control.php lokalisiert offene 4AP-Entfernungsanträge');
        $this->assertTrue(str_contains($rolesView, 'Permission::translateDescription('), 'roles.php lokalisiert offene 4AP-Anträge');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion fehlgeschlagen: %s (Erwartet: %s, Erhalten: %s)',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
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
    (new LocaleAndTranslatorTest())->runAll();
}
