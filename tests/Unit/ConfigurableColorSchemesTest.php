<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\SystemSettingsController;
use App\Controllers\AppearanceController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveAppearanceSettingsDto;
use App\Enums\ColorScheme;
use App\Exceptions\HttpRedirectException;
use App\Exceptions\ValidationException;
use App\Middleware\MaintenanceModeMiddleware;
use App\Repositories\AuditLogRepository;
use App\Services\ColorSchemeService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrations-Tests für F-062:
 * Globale Farbschemata & Corporate-Design-Konfiguration in den Systemeinstellungen.
 */
final class ConfigurableColorSchemesTest
{
    private int $assertions = 0;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-11-13 22:00:00');
            }
        };
    }

    public function runAll(): void
    {
        $this->testColorSchemeEnumCasesAndMetadata();
        $this->testWcagContrastAndDerivedTokensCalculation();
        $this->testSaveAndGetSettingsWithAuditTrailAndRuntimeFiles();
        $this->testValidationRejectsInvalidHexColors();
        $this->testControllerSaveAppearanceAndLayoutIntegration();
        $this->testReadOnlyStorageDirectoryAndAppearanceControllerDelivery();

        echo "[OK] ConfigurableColorSchemesTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testColorSchemeEnumCasesAndMetadata(): void
    {
        $cases = ColorScheme::cases();
        $this->assert(count($cases) === 7, 'ColorScheme umfasst exakt 7 Optionen (6 kuratierte Paletten + Custom)');

        foreach ($cases as $case) {
            $this->assert($case->label() !== '', "Label für {$case->value} darf nicht leer sein");
            $this->assert($case->shortLabel() !== '', "ShortLabel für {$case->value} darf nicht leer sein");
            $this->assert($case->description() !== '', "Beschreibung für {$case->value} darf nicht leer sein");
            $colors = $case->defaultColors();
            $this->assert(ColorSchemeService::isValidHexColor($colors['primary_light']), "Gültige primary_light Hex-Farbe für {$case->value}");
            $this->assert(ColorSchemeService::isValidHexColor($colors['primary_dark']), "Gültige primary_dark Hex-Farbe für {$case->value}");
            $this->assert(ColorSchemeService::isValidHexColor($colors['sidebar_bg']), "Gültige sidebar_bg Hex-Farbe für {$case->value}");
            $this->assert(ColorSchemeService::isValidHexColor($colors['text_main']), "Gültige text_main Hex-Farbe für {$case->value}");
            $this->assert(ColorSchemeService::isValidHexColor($colors['text_sidebar']), "Gültige text_sidebar Hex-Farbe für {$case->value}");
            $this->assert(ColorSchemeService::isValidHexColor($colors['text_on_primary']), "Gültige text_on_primary Hex-Farbe für {$case->value}");
        }

        $this->assert(ColorScheme::CUSTOM->isCustom() === true, 'CUSTOM::isCustom() gibt true zurück');
        $this->assert(ColorScheme::BLUE->isCustom() === false, 'BLUE::isCustom() gibt false zurück');
    }

    private function testWcagContrastAndDerivedTokensCalculation(): void
    {
        $bwRatio = ColorSchemeService::calculateContrastRatio('#000000', '#ffffff');
        $this->assert(abs($bwRatio - 21.0) < 0.05, 'Kontrastverhältnis Schwarz/Weiß beträgt 21:1');

        $sameRatio = ColorSchemeService::calculateContrastRatio('#2563eb', '#2563eb');
        $this->assert(abs($sameRatio - 1.0) < 0.01, 'Kontrastverhältnis identischer Farben beträgt 1:1');

        $optimal = ColorSchemeService::suggestOptimalTextColors('#0d9488', '#0f292e');
        $this->assert(ColorSchemeService::isValidHexColor($optimal['text_main']), 'suggestOptimalTextColors liefert gültige Haupttextfarbe');
        $this->assert($optimal['text_sidebar'] === '#f8fafc', 'suggestOptimalTextColors liefert helle Schrift auf dunkler Sidebar');
        $this->assert($optimal['text_on_primary'] === '#ffffff', 'suggestOptimalTextColors liefert weiße Schrift auf Teal-Primärfarbe');

        $tokens = ColorSchemeService::computeDerivedTokens('#0d9488', '#0f292e', '#0c2427', '#f0fdfa', '#ffffff');
        $this->assert($tokens['light']['--primary'] === '#0d9488', 'Light-Token --primary entspricht gewählter Primärfarbe');
        $this->assert($tokens['light']['--bg-sidebar'] === '#0f292e', 'Light-Token --bg-sidebar entspricht gewählter Sidebar-Farbe');
        $this->assert($tokens['light']['--text-main'] === '#0c2427', 'Light-Token --text-main entspricht gewählter Haupttextfarbe');
        $this->assert(isset($tokens['light']['--text-secondary']) && isset($tokens['light']['--text-muted']), 'Abgeleitete Sekundär- und Muted-Schriftfarben werden erzeugt');
        $this->assert($tokens['contrast']['wcag_primary_passed'] === true, 'Teal erfüllt WCAG-Mindestkontrast auf Buttons');
        $this->assert($tokens['contrast']['wcag_sidebar_passed'] === true, 'Dunkle Teal-Sidebar erfüllt WCAG AA (4.5:1)');
        $this->assert($tokens['contrast']['wcag_text_main_passed'] === true, 'Haupttextfarbe erfüllt WCAG AA (4.5:1)');
        $this->assert($tokens['light']['--text-sidebar-main'] === '#f0fdfa', 'Dunkle Sidebar übernimmt konfigurierte Sidebar-Schriftfarbe');

        // Intelligente Dark-Mode-Adaption für dunkle Haupttextfarbe
        $darkSurfaceContrast = ColorSchemeService::calculateContrastRatio($tokens['dark']['--text-main'], '#1e293b');
        $this->assert($darkSurfaceContrast >= 7.0, 'Dark-Mode adaptiert dunkle Haupttextfarbe automatisch kontraststark auf #1e293b');

        // Helle Sidebar-Farbe muss automatisch dunklen Text erhalten, wenn keine explizite Sidebar-Schrift übergeben wird
        $lightSidebarTokens = ColorSchemeService::computeDerivedTokens('#2563eb', '#f1f5f9');
        $this->assert($lightSidebarTokens['light']['--text-sidebar-main'] === '#0f172a', 'Helle Sidebar erhält dunklen Navigationstext (#0f172a)');
        $this->assert($lightSidebarTokens['contrast']['wcag_sidebar_passed'] === true, 'Helle Sidebar erfüllt mit dunklem Text WCAG AA');

        $css = ColorSchemeService::generateCustomSchemeCss('#4f46e5', '#131633', '#121530', '#f5f7ff', '#ffffff');
        $this->assert(str_contains($css, 'html[data-color-scheme="custom"]'), 'Generiertes CSS enthält Light-Mode-Selektor');
        $this->assert(str_contains($css, 'html[data-color-scheme="custom"][data-theme="dark"]'), 'Generiertes CSS enthält Dark-Mode-Selektor');
        $this->assert(str_contains($css, '--primary: #4f46e5;'), 'Generiertes CSS enthält Primärfarbe');
        $this->assert(str_contains($css, '--text-main: #121530;'), 'Generiertes CSS enthält Haupttextfarbe');
    }

    private function testSaveAndGetSettingsWithAuditTrailAndRuntimeFiles(): void
    {
        $pdo = new MockColorSchemePdo();

        /** @var list<RecordAuditLogDto> $recordedAudits */
        $recordedAudits = [];
        $auditRepo = new class($pdo, $recordedAudits) extends AuditLogRepository {
            /** @param list<RecordAuditLogDto> $ref */
            public function __construct(PDO $pdo, private array &$ref)
            {
                parent::__construct($pdo);
            }

            public function record(RecordAuditLogDto $dto): int
            {
                $this->ref[] = $dto;
                return count($this->ref);
            }
        };

        $tmpDir = sys_get_temp_dir() . '/serviceanker_test_f062_' . uniqid();
        @mkdir($tmpDir, 0775, true);
        $cacheFile = $tmpDir . '/appearance.json';
        $cssFile   = $tmpDir . '/custom-scheme.css';

        try {
            $service = new ColorSchemeService($pdo, $auditRepo, $this->clock, $cacheFile, $cssFile);

            $initial = $service->getSettings();
            $this->assert($initial->colorScheme === ColorScheme::BLUE, 'Standard-Farbschema ist ServiceAnker Blau');
            $this->assert($initial->customPrimaryColor === '#2563eb', 'Standard-Primärfarbe ist #2563eb');
            $this->assert($initial->customTextMainColor === '#0f172a', 'Standard-Haupttextfarbe ist #0f172a');

            $saved = $service->saveSettings(
                new SaveAppearanceSettingsDto(
                    colorScheme:              ColorScheme::CUSTOM,
                    customPrimaryColor:       '#059669',
                    customSidebarColor:       '#0B241C',
                    customTextMainColor:      '#09221A',
                    customTextSidebarColor:   '#ECFDF5',
                    customTextOnPrimaryColor: '#FFFFFF',
                ),
                actorUserId: 42,
                ip:          '127.0.0.1',
                ua:          'PHPUnit-F062',
            );

            $this->assert($saved->colorScheme === ColorScheme::CUSTOM, 'Gespeichertes Schema ist CUSTOM');
            $this->assert($saved->customPrimaryColor === '#059669', 'Primärfarbe wurde normalisiert gespeichert');
            $this->assert($saved->customSidebarColor === '#0b241c', 'Sidebar-Farbe wurde in Kleinbuchstaben normalisiert gespeichert');
            $this->assert($saved->customTextMainColor === '#09221a', 'Haupttextfarbe wurde in Kleinbuchstaben normalisiert gespeichert');
            $this->assert($saved->customTextSidebarColor === '#ecfdf5', 'Sidebar-Schriftfarbe wurde normalisiert gespeichert');
            $this->assert($saved->customTextOnPrimaryColor === '#ffffff', 'Button-Schriftfarbe wurde normalisiert gespeichert');

            $reloaded = $service->getSettings();
            $this->assert($reloaded->colorScheme === ColorScheme::CUSTOM, 'Reload aus DB liefert CUSTOM');
            $this->assert($reloaded->customPrimaryColor === '#059669', 'Reload aus DB liefert #059669');
            $this->assert($reloaded->customTextMainColor === '#09221a', 'Reload aus DB liefert #09221a');

            $this->assert(count($recordedAudits) === 1, 'Exakt ein Audit-Log-Eintrag wurde geschrieben');
            $this->assert($recordedAudits[0]->action === 'appearance.settings.updated', 'Audit-Action lautet appearance.settings.updated');
            $this->assert(($recordedAudits[0]->oldValues['color_scheme'] ?? '') === 'blue', 'Audit-Log dokumentiert alten Zustand blue');
            $this->assert(($recordedAudits[0]->newValues['color_scheme'] ?? '') === 'custom', 'Audit-Log dokumentiert neuen Zustand custom');
            $this->assert(($recordedAudits[0]->newValues['custom_text_main_color'] ?? '') === '#09221a', 'Audit-Log dokumentiert neue Haupttextfarbe');

            $this->assert(is_file($cacheFile), 'Laufzeit-Cache appearance.json wurde erzeugt');
            $this->assert(is_file($cssFile), 'Custom-Stylesheet custom-scheme.css wurde erzeugt');
            $cssContent = (string) file_get_contents($cssFile);
            $this->assert(str_contains($cssContent, '--primary: #059669;'), 'custom-scheme.css enthält gespeicherte Primärfarbe');
            $this->assert(str_contains($cssContent, '--text-main: #09221a;'), 'custom-scheme.css enthält gespeicherte Haupttextfarbe');

            $layoutData = $service->resolveLayoutData();
            $this->assert($layoutData['colorScheme'] === 'custom', 'resolveLayoutData liefert custom');
        } finally {
            @unlink($cacheFile);
            @unlink($cssFile);
            @rmdir($tmpDir);
        }
    }

    private function testValidationRejectsInvalidHexColors(): void
    {
        $service = new ColorSchemeService(
            pdo: new MockColorSchemePdo(),
            auditLogRepository: null,
            clock: $this->clock,
            cacheFilePath: sys_get_temp_dir() . '/sa_invalid_cache.json',
            customCssFilePath: sys_get_temp_dir() . '/sa_invalid_custom.css',
        );

        $thrown = false;
        try {
            $service->saveSettings(
                new SaveAppearanceSettingsDto(
                    colorScheme:              ColorScheme::CUSTOM,
                    customPrimaryColor:       'not-a-hex',
                    customSidebarColor:       '#12345',
                    customTextMainColor:      '#GGGGGG',
                    customTextSidebarColor:   'bad',
                    customTextOnPrimaryColor: '#12',
                ),
                actorUserId: 1,
            );
        } catch (ValidationException $e) {
            $thrown = true;
            $this->assert(isset($e->errors()['custom_primary_color']), 'Validierungsfehler für custom_primary_color gemeldet');
            $this->assert(isset($e->errors()['custom_sidebar_color']), 'Validierungsfehler für custom_sidebar_color gemeldet');
            $this->assert(isset($e->errors()['custom_text_main_color']), 'Validierungsfehler für custom_text_main_color gemeldet');
            $this->assert(isset($e->errors()['custom_text_sidebar_color']), 'Validierungsfehler für custom_text_sidebar_color gemeldet');
            $this->assert(isset($e->errors()['custom_text_on_primary_color']), 'Validierungsfehler für custom_text_on_primary_color gemeldet');
        }

        $this->assert($thrown, 'ValidationException muss bei ungültigen Hex-Farbwerten geworfen werden');
    }

    private function testControllerSaveAppearanceAndLayoutIntegration(): void
    {
        $pdo = new MockColorSchemePdo();

        $tmpDir = sys_get_temp_dir() . '/serviceanker_ctrl_f062_' . uniqid();
        @mkdir($tmpDir, 0775, true);
        $cacheFile = $tmpDir . '/appearance.json';
        $cssFile   = $tmpDir . '/custom-scheme.css';

        Response::$redirectHandler = static function (string $url, int $statusCode = 302): never {
            throw new HttpRedirectException($url, $statusCode);
        };

        try {
            $schemeService = new ColorSchemeService($pdo, null, $this->clock, $cacheFile, $cssFile);
            $controller = new SystemSettingsController(colorSchemeService: $schemeService);

            Session::set('user_id', 1);
            $_POST = [
                'color_scheme'         => 'emerald',
                'custom_primary_color' => '#059669',
                'custom_sidebar_color' => '#0b241c',
            ];
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI']    = '/admin/settings/appearance';
            $request = new Request();

            $redirectUrl = '';
            try {
                $controller->saveAppearance($request);
            } catch (HttpRedirectException $redirect) {
                $redirectUrl = $redirect->url;
            }

            $this->assert($redirectUrl === '/admin/settings/platform?tab=appearance', 'Controller leitet nach Speichern auf /admin/settings/platform?tab=appearance weiter');
            $this->assert($schemeService->getSettings()->colorScheme === ColorScheme::EMERALD, 'Farbschema EMERALD wurde über Controller gespeichert');

            $appLayout = (string) file_get_contents(dirname(__DIR__, 2) . '/views/layouts/app.php');
            $guestLayout = (string) file_get_contents(dirname(__DIR__, 2) . '/views/layouts/guest.php');
            $mainCss = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/main.css');

            $this->assert(str_contains($appLayout, 'data-color-scheme="<?= e($activeColorScheme) ?>"'), 'layouts/app.php rendert data-color-scheme am html-Element');
            $this->assert(str_contains($guestLayout, 'data-color-scheme="<?= e($activeColorScheme) ?>"'), 'layouts/guest.php rendert data-color-scheme am html-Element');
            $this->assert(str_contains($mainCss, 'html[data-color-scheme="teal"]'), 'main.css definiert Palette teal');
            $this->assert(str_contains($mainCss, 'html[data-color-scheme="emerald"]'), 'main.css definiert Palette emerald');
            $this->assert(str_contains($mainCss, 'html[data-color-scheme="indigo"]'), 'main.css definiert Palette indigo');
            $this->assert(str_contains($mainCss, 'html[data-color-scheme="amber"]'), 'main.css definiert Palette amber');
            $this->assert(str_contains($mainCss, 'html[data-color-scheme="slate"]'), 'main.css definiert Palette slate');

            // Regressionstest: Sidebar-Elemente & Login-Hintergrund müssen Design-Tokens statt hartkodierter Farben nutzen
            $this->assert(
                (bool) preg_match('/\.nav-link\s*\{[^}]*color:\s*var\(--text-sidebar-main\)/s', $mainCss),
                'main.css nutzt var(--text-sidebar-main) für .nav-link statt hartkodierter Schriftfarbe'
            );
            $this->assert(
                (bool) preg_match('/\.nav-group\s+summary\.nav-section\s*\{[^}]*color:\s*var\(--text-sidebar-muted\)/s', $mainCss),
                'main.css nutzt var(--text-sidebar-muted) für Sektions-Titel in der Sidebar'
            );
            $this->assert(
                (bool) preg_match('/\.sidebar-flyout-header\s*\{[^}]*color:\s*var\(--text-sidebar-muted\)/s', $mainCss),
                'main.css nutzt var(--text-sidebar-muted) für den Sidebar-Flyout-Header'
            );
            $this->assert(
                (bool) preg_match('/\.sidebar-footer-link\s*\{[^}]*color:\s*var\(--text-sidebar-muted\)/s', $mainCss),
                'main.css nutzt var(--text-sidebar-muted) für den Sidebar-Footer-Link'
            );
            $this->assert(
                (bool) preg_match('/\.layout-guest\s*\{[^}]*var\(--bg-sidebar\)/s', $mainCss),
                'main.css nutzt var(--bg-sidebar) für den Login-Hintergrund (.layout-guest)'
            );
        } finally {
            Response::$redirectHandler = null;
            @unlink($cacheFile);
            @unlink($cssFile);
            @rmdir($tmpDir);
        }
    }

    private function testReadOnlyStorageDirectoryAndAppearanceControllerDelivery(): void
    {
        $rootDir = dirname(__DIR__, 2);

        // 1. Statische Datei unter public/assets/css/ existiert nicht mehr (public/ bleibt 100 % schreibgeschützt)
        $this->assert(
            !is_file($rootDir . '/public/assets/css/custom-scheme.css'),
            'public/assets/css/custom-scheme.css wurde aus dem schreibgeschützten public/-Verzeichnis entfernt'
        );
        $this->assert(
            ColorSchemeService::CUSTOM_CSS_RELATIVE_PATH === 'storage/appearance/custom-scheme.css',
            'ColorSchemeService speichert generiertes CSS standardmäßig unter storage/appearance/custom-scheme.css'
        );

        // 2. Layouts binden /appearance/custom-scheme.css ein
        $appLayout   = (string) file_get_contents($rootDir . '/views/layouts/app.php');
        $guestLayout = (string) file_get_contents($rootDir . '/views/layouts/guest.php');
        $this->assert(str_contains($appLayout, 'href="/appearance/custom-scheme.css?v='), 'layouts/app.php verweist auf /appearance/custom-scheme.css');
        $this->assert(str_contains($guestLayout, 'href="/appearance/custom-scheme.css?v='), 'layouts/guest.php verweist auf /appearance/custom-scheme.css');

        // 3. MaintenanceModeMiddleware erlaubt CSS-Route auch im Wartungsmodus
        $flagTmp = sys_get_temp_dir() . '/sa_maint_css_' . uniqid() . '.flag';
        file_put_contents($flagTmp, '{"reason":"test"}');
        try {
            $_SESSION = [];
            $mw = new MaintenanceModeMiddleware($flagTmp);
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI']    = '/appearance/custom-scheme.css?v=123';
            $_GET                      = ['v' => '123'];
            $this->assert(
                $mw->isAllowed(new Request()),
                'MaintenanceModeMiddleware erlaubt /appearance/custom-scheme.css'
            );
            $_SERVER['REQUEST_URI'] = '/assets/css/custom-scheme.css';
            $_GET                   = [];
            $this->assert(
                $mw->isAllowed(new Request()),
                'MaintenanceModeMiddleware erlaubt Legacy-Alias /assets/css/custom-scheme.css'
            );
        } finally {
            @unlink($flagTmp);
            $_GET = [];
        }

        // 4. AppearanceController liefert gecachtes CSS und generiert fehlendes CSS automatisch (inkl. Cache-Header)
        $tmpDir    = sys_get_temp_dir() . '/serviceanker_appearance_ctrl_' . uniqid();
        $cacheFile = $tmpDir . '/storage/appearance.json';
        $cssFile   = $tmpDir . '/storage/appearance/custom-scheme.css';
        @mkdir($tmpDir . '/storage', 0775, true);

        $captured = ['content' => '', 'status' => 0, 'maxAge' => -1];
        Response::$cssHandler = static function (string $content, int $status, int $maxAge) use (&$captured): never {
            $captured = ['content' => $content, 'status' => $status, 'maxAge' => $maxAge];
            throw new RuntimeException('CSS_CAPTURED');
        };

        try {
            $pdo = new MockColorSchemePdo();
            $service = new ColorSchemeService($pdo, null, $this->clock, $cacheFile, $cssFile);
            $service->saveSettings(
                new SaveAppearanceSettingsDto(
                    colorScheme:              ColorScheme::CUSTOM,
                    customPrimaryColor:       '#7c3aed',
                    customSidebarColor:       '#1e1b4b',
                    customTextMainColor:      '#0f172a',
                    customTextSidebarColor:   '#f8fafc',
                    customTextOnPrimaryColor: '#ffffff',
                ),
                actorUserId: 1,
            );

            $this->assert(is_file($cssFile), 'ColorSchemeService erzeugt storage/appearance/custom-scheme.css');

            // 4a. Auslieferung mit ?v= nutzt 1-Jahr-Cache (31536000)
            $ctrl = new AppearanceController($service, $cssFile);
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI']    = '/appearance/custom-scheme.css?v=1700000000';
            $_GET                      = ['v' => '1700000000'];
            try {
                $ctrl->serveCustomSchemeCss(new Request());
            } catch (RuntimeException $e) {
                $this->assert($e->getMessage() === 'CSS_CAPTURED', 'Response::css wurde aufgerufen');
            }
            $this->assert($captured['status'] === 200, 'AppearanceController liefert HTTP 200');
            $this->assert($captured['maxAge'] === 31536000, 'Mit ?v= wird 1-Jahr-Cache gesetzt');
            $this->assert(str_contains($captured['content'], '--primary: #7c3aed;'), 'Ausgeliefertes CSS enthält gespeicherte Primärfarbe');

            // 4b. Fehlt die Datei (z. B. nach frischem Volume-Mount), wird sie automatisch aus DB/Settings regeneriert
            @unlink($cssFile);
            $this->assert(!is_file($cssFile), 'CSS-Datei wurde entfernt um frisches Volume zu simulieren');
            $captured = ['content' => '', 'status' => 0, 'maxAge' => -1];
            $_SERVER['REQUEST_URI'] = '/appearance/custom-scheme.css';
            $_GET                   = [];
            try {
                $ctrl->serveCustomSchemeCss(new Request());
            } catch (RuntimeException $e) {
                $this->assert($e->getMessage() === 'CSS_CAPTURED', 'Response::css wurde im Fallback-Pfad aufgerufen');
            }
            $this->assert($captured['status'] === 200, 'Fallback liefert HTTP 200');
            $this->assert($captured['maxAge'] === 300, 'Ohne ?v= wird Kurzzeit-Cache (300s) gesetzt');
            $this->assert(str_contains($captured['content'], '--primary: #7c3aed;'), 'Fallback regeneriert gespeicherte Primärfarbe');
            $this->assert(is_file($cssFile), 'Fallback schreibt Cache-Datei unter storage/appearance/custom-scheme.css neu');
        } finally {
            Response::$cssHandler = null;
            @unlink($cssFile);
            @unlink($cacheFile);
            @rmdir($tmpDir . '/storage/appearance');
            @rmdir($tmpDir . '/storage');
            @rmdir($tmpDir);
        }
    }
}

final class MockColorSchemePdo extends PDO
{
    /** @var array<string, string> */
    public array $settings = [];
    private bool $inTx = false;

    public function __construct()
    {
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

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return new MockColorSchemeStmt($this->settings);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new MockColorSchemePreparedStmt($this);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return '1';
    }
}

final class MockColorSchemeStmt extends PDOStatement
{
    /** @var list<array{setting_key: string, setting_value: string}> */
    private array $rows = [];
    private int $idx = 0;

    /**
     * @param array<string, string> $settings
     */
    public function __construct(array $settings)
    {
        foreach ($settings as $k => $v) {
            $this->rows[] = ['setting_key' => $k, 'setting_value' => $v];
        }
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->idx >= count($this->rows)) {
            return false;
        }
        return $this->rows[$this->idx++];
    }
}

final class MockColorSchemePreparedStmt extends PDOStatement
{
    public function __construct(private MockColorSchemePdo $pdo)
    {
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== null && isset($params[':key'], $params[':val'])) {
            $this->pdo->settings[(string) $params[':key']] = (string) $params[':val'];
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return 0;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ConfigurableColorSchemesTest())->runAll();
}
