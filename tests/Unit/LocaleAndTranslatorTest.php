<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleFormatter;
use App\Core\LocaleRegistry;
use App\Core\Request;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\UpdateLocalizationSettingsDto;
use App\DTOs\UpdateUserLocaleDto;
use App\Enums\SystemEmailTemplate;
use App\Enums\TicketStatus;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\EmailNotificationTemplateRepository;
use App\Repositories\UserRepository;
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

        // Standardzustand ohne DB-Werte: nur 'de' aktiviert
        $initial = $service->getSettings();
        $this->assertSame('de', $initial->defaultLocale, 'Initialer Standard ist de');
        $this->assertSame(['de'], $initial->enabledLocales, 'Initial ist nur de aktiviert');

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
