<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\SystemSettingsController;
use App\Controllers\AppearanceController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\DemoMode;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\SvgSanitizer;
use App\DTOs\CustomModePaletteDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveAppearanceSettingsDto;
use App\DTOs\SaveBrandingSettingsDto;
use App\DTOs\UploadedFileDto;
use App\Enums\BrandLogoDisplayMode;
use App\Enums\ColorScheme;
use App\Enums\DarkModeMood;
use App\Exceptions\HttpRedirectException;
use App\Exceptions\ValidationException;
use App\Middleware\DemoModeRestrictionMiddleware;
use App\Middleware\MaintenanceModeMiddleware;
use App\Repositories\AuditLogRepository;
use App\Services\BrandingService;
use App\Services\ColorSchemeService;
use App\Services\TotpService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-, Sicherheits- & Integrations-Tests für F-116:
 * Erweitertes Corporate-Design-Studio (Hell & Dunkel) & Umfassendes White-Labeling.
 */
final class CorporateDesignStudioAndBrandingTest
{
    private int $assertions = 0;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-27 14:00:00');
            }
        };
    }

    public function runAll(): void
    {
        $this->testEnumsAndCuratedStudioPresets();
        $this->testSeparateLightDarkTokensOverridesAndTopbarAutoContrast();
        $this->testDarkModeMoodDerivationAndFivePointWcag();
        $this->testStudioPersistenceLegacyCompatibilityAndJsonImportExport();
        $this->testSvgSanitizerSecurityAndAllowlist();
        $this->testBrandingServiceUploadsValidationContainmentAndRemoval();
        $this->testAppearanceControllerBrandAssetsAndMaintenanceAllowlist();
        $this->testSystemSettingsControllerStudioV2ExportAndBranding();
        $this->testWhiteLabelingLayoutAndServiceIntegration();
        $this->testBrandingDisabledInDemoMode();

        echo "[OK] CorporateDesignStudioAndBrandingTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testEnumsAndCuratedStudioPresets(): void
    {
        $this->assert(count(DarkModeMood::cases()) === 3, 'DarkModeMood besitzt 3 Grundstimmungen (neutral, slate, tinted)');
        foreach (DarkModeMood::cases() as $mood) {
            $this->assert($mood->label('de') !== '' && !str_starts_with($mood->label('de'), 'enums.'), "DE-Label für DarkModeMood::{$mood->value} vorhanden");
            $this->assert($mood->label('en') !== '' && !str_starts_with($mood->label('en'), 'enums.'), "EN-Label für DarkModeMood::{$mood->value} vorhanden");
            $this->assert($mood->description('de') !== '', "DE-Beschreibung für DarkModeMood::{$mood->value} vorhanden");
            $this->assert($mood->description('en') !== '', "EN-Beschreibung für DarkModeMood::{$mood->value} vorhanden");
        }

        $this->assert(count(BrandLogoDisplayMode::cases()) === 2, 'BrandLogoDisplayMode besitzt 2 Modi');
        foreach (BrandLogoDisplayMode::cases() as $disp) {
            $this->assert($disp->label('de') !== '' && !str_starts_with($disp->label('de'), 'enums.'), "DE-Label für BrandLogoDisplayMode::{$disp->value} vorhanden");
            $this->assert($disp->label('en') !== '' && !str_starts_with($disp->label('en'), 'enums.'), "EN-Label für BrandLogoDisplayMode::{$disp->value} vorhanden");
        }

        foreach (ColorScheme::cases() as $scheme) {
            $preset = $scheme->studioPreset();
            $this->assert(DarkModeMood::tryFrom($preset['dark_mood']) !== null, "Gültiger dark_mood im Studio-Preset für {$scheme->value}");
            foreach (['light', 'dark'] as $m) {
                foreach (CustomModePaletteDto::CORE_KEYS as $k) {
                    $this->assert(
                        ColorSchemeService::isValidHexColor((string) ($preset[$m][$k] ?? '')),
                        "Gültiger Hex-Wert für {$scheme->value}.{$m}.{$k}"
                    );
                }
            }
        }
    }

    private function testSeparateLightDarkTokensOverridesAndTopbarAutoContrast(): void
    {
        $lightOverrides = CustomModePaletteDto::emptyOverrides();
        $lightOverrides['bg_topbar'] = '#141824'; // Dunkle Corporate-Topbar, text_topbar bleibt Auto!
        $lightOverrides['border_color'] = '#d6d3d1';

        $light = new CustomModePaletteDto(
            primary:         '#b45309',
            textOnPrimary:   '#ffffff',
            bgBody:          '#f7f5f2',
            bgSurface:       '#fffdfa',
            textMain:        '#1c1917',
            bgSidebar:       '#1c1917',
            textSidebarMain: '#fafaf9',
            overrides:       $lightOverrides,
        );

        $darkOverrides = CustomModePaletteDto::emptyOverrides();
        $darkOverrides['bg_input'] = '#101012';
        $darkOverrides['primary_hover'] = '#d97706';

        $dark = new CustomModePaletteDto(
            primary:         '#f59e0b',
            textOnPrimary:   '#1c1917',
            bgBody:          '#121316',
            bgSurface:       '#1b1d22',
            textMain:        '#f4f4f5',
            bgSidebar:       '#0c0d10',
            textSidebarMain: '#fafaf9',
            overrides:       $darkOverrides,
        );

        $computed = ColorSchemeService::computePaletteTokens($light, $dark);

        $this->assert($computed['light']['--bg-body'] === '#f7f5f2', 'Warmer Hell-Seitenhintergrund wird exakt übernommen');
        $this->assert($computed['light']['--bg-surface'] === '#fffdfa', 'Warme Hell-Kartenfläche wird exakt übernommen');
        $this->assert($computed['light']['--border-color'] === '#d6d3d1', 'Expliziter border_color-Override greift');
        $this->assert($computed['light']['--bg-topbar'] === '#141824', 'Expliziter bg_topbar-Override greift');
        $this->assert($computed['light']['--text-topbar'] === '#f8fafc', 'Auto-Topbar-Text passt sich bei dunkler Custom-Topbar automatisch auf hell (#f8fafc) an');
        $this->assert($computed['light_contrast']['topbar']['passed'] === true, 'Topbar-WCAG-Prüfung bestanden trotz dunkler Custom-Topbar');

        $this->assert($computed['dark']['--bg-body'] === '#121316', 'Neutral-Anthrazit-Dunkel-Body wird exakt übernommen');
        $this->assert($computed['dark']['--bg-input'] === '#101012', 'Dunkel-Input-Override greift unabhängig von Hell');
        $this->assert($computed['dark']['--primary-hover'] === '#d97706', 'Dunkel-Primary-Hover-Override greift');
        $this->assert($computed['dark']['--bg-topbar'] === '#1b1d22', 'Dunkel-Topbar erbt ohne Override von Dunkel-Kartenfläche');
        $this->assert(isset($computed['dark']['--bg-disabled']) && isset($computed['dark']['--text-topbar-muted']), 'Hilfs-Tokens --bg-disabled und --text-topbar-muted werden abgeleitet');

        $css = ColorSchemeService::generateCustomSchemeCssFromPalettes($light, $dark);
        $this->assert(str_contains($css, '--bg-body: #f7f5f2;'), 'CSS enthält benutzerdefinierte Hell-Body-Farbe');
        $this->assert(str_contains($css, '--bg-topbar: #141824;'), 'CSS enthält benutzerdefinierte Hell-Topbar-Farbe');
        $this->assert(str_contains($css, '--bg-body: #121316;'), 'CSS enthält benutzerdefinierte Dunkel-Body-Farbe');
        $this->assert(str_contains($css, '--bg-input: #101012;'), 'CSS enthält Dunkel-Input-Override');
    }

    private function testDarkModeMoodDerivationAndFivePointWcag(): void
    {
        $light = new CustomModePaletteDto(
            primary:         '#b91c1c',
            textOnPrimary:   '#ffffff',
            bgBody:          '#faf7f5',
            bgSurface:       '#ffffff',
            textMain:        '#1c1917',
            bgSidebar:       '#1f1515',
            textSidebarMain: '#fef2f2',
            overrides:       CustomModePaletteDto::emptyOverrides(),
        );

        $neutralDark = ColorSchemeService::deriveDarkPaletteFromLight($light, DarkModeMood::NEUTRAL);
        $slateDark   = ColorSchemeService::deriveDarkPaletteFromLight($light, DarkModeMood::SLATE);
        $tintedDark  = ColorSchemeService::deriveDarkPaletteFromLight($light, DarkModeMood::TINTED);

        $this->assert($neutralDark->bgSurface === '#1b1d22', 'Neutral-Anthrazit erzeugt neutral-dunkle Kartenfläche');
        $this->assert($slateDark->bgSurface === '#1e293b', 'Tief-Schiefer erzeugt Slate-Kartenfläche');
        $this->assert($tintedDark->bgSurface !== $neutralDark->bgSurface && $tintedDark->bgSurface !== $slateDark->bgSurface, 'Subtil markengetönt erzeugt eigenständige getönte Kartenfläche');

        foreach ([$neutralDark, $slateDark, $tintedDark] as $derivedDark) {
            $res = ColorSchemeService::resolveModeTokens($derivedDark, true);
            $this->assert(count($res['contrast']) === 5, '5-Punkte-WCAG-Prüfung liefert exakt 5 Paare');
            foreach (['text_main', 'text_secondary', 'sidebar', 'primary', 'topbar'] as $pair) {
                $this->assert($res['contrast'][$pair]['passed'] === true, "Abgeleiteter Dunkel-Modus besteht WCAG für {$pair}");
            }
        }

        // Niedriger Kontrast auf kundenspezifischer dunkler Fläche wird sauber gegen echte Fläche (nicht #ffffff!) erkannt
        $badLight = new CustomModePaletteDto(
            primary:         '#facc15',
            textOnPrimary:   '#ffffff',
            bgBody:          '#ffffff',
            bgSurface:       '#f1f5f9',
            textMain:        '#cbd5e1',
            bgSidebar:       '#e2e8f0',
            textSidebarMain: '#f8fafc',
            overrides:       CustomModePaletteDto::emptyOverrides(),
        );
        $badRes = ColorSchemeService::resolveModeTokens($badLight, false);
        $this->assert($badRes['contrast']['text_main']['passed'] === false, 'Schlechter Haupttext-Kontrast gegen reale bg_surface wird als nicht bestanden erkannt');
        $this->assert($badRes['contrast']['sidebar']['passed'] === false, 'Schlechter Sidebar-Kontrast wird als nicht bestanden erkannt');
        $this->assert($badRes['contrast']['primary']['passed'] === false, 'Schlechter Button-Kontrast (Weiß auf Gelb) wird als nicht bestanden erkannt');
    }

    private function testStudioPersistenceLegacyCompatibilityAndJsonImportExport(): void
    {
        $pdo = new MockStudioPdo();
        /** @var list<RecordAuditLogDto> $audits */
        $audits = [];
        $auditRepo = new class($pdo, $audits) extends AuditLogRepository {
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

        $tmpDir    = sys_get_temp_dir() . '/sa_studio_v2_' . uniqid();
        @mkdir($tmpDir, 0750, true);
        $cacheFile = $tmpDir . '/appearance.json';
        $cssFile   = $tmpDir . '/custom-scheme.css';

        try {
            // 1. Legacy-5-Keys in DB ohne custom_palette_json müssen verlustfrei laden
            $pdo->settings = [
                'appearance.color_scheme'                 => 'custom',
                'appearance.custom_primary_color'         => '#0d9488',
                'appearance.custom_sidebar_color'         => '#0f292e',
                'appearance.custom_text_main_color'       => '#0c2427',
                'appearance.custom_text_sidebar_color'    => '#f0fdfa',
                'appearance.custom_text_on_primary_color' => '#ffffff',
            ];
            $service = new ColorSchemeService($pdo, $auditRepo, $this->clock, $cacheFile, $cssFile);
            $legacyDto = $service->getSettings();
            $this->assert($legacyDto->colorScheme === ColorScheme::CUSTOM, 'Legacy-Instanz lädt CUSTOM');
            $this->assert($legacyDto->resolvedLightPalette()->primary === '#0d9488', 'Legacy-Primärfarbe wird in v2-Light-Palette übernommen');
            $this->assert($legacyDto->darkSyncEnabled === true, 'Legacy-Instanz startet mit darkSyncEnabled=true');

            // Vorhandenen Branding-Block in appearance.json ablegen, um Erhalt zu testen
            file_put_contents($cacheFile, json_encode(['branding' => ['app_name' => 'MusterPortal']]));

            // 2. Vollständige v2-Konfiguration (getrennt Hell & Dunkel + Overrides) speichern
            $lightOv = CustomModePaletteDto::emptyOverrides();
            $lightOv['bg_topbar'] = '#102a43';
            $darkOv = CustomModePaletteDto::emptyOverrides();
            $darkOv['border_color'] = '#3f3f46';

            $lightPal = new CustomModePaletteDto('#0284c7', '#ffffff', '#f8fafc', '#ffffff', '#0f172a', '#0c2438', '#f0f9ff', $lightOv);
            $darkPal  = new CustomModePaletteDto('#38bdf8', '#082f49', '#121316', '#1b1d22', '#f4f4f5', '#090a0d', '#f0f9ff', $darkOv);

            $saved = $service->saveSettings(
                new SaveAppearanceSettingsDto(
                    colorScheme:              ColorScheme::CUSTOM,
                    customPrimaryColor:       $lightPal->primary,
                    customSidebarColor:       $lightPal->bgSidebar,
                    customTextMainColor:      $lightPal->textMain,
                    customTextSidebarColor:   $lightPal->textSidebarMain,
                    customTextOnPrimaryColor: $lightPal->textOnPrimary,
                    darkSyncEnabled:          false,
                    darkMood:                 DarkModeMood::NEUTRAL,
                    lightPalette:             $lightPal,
                    darkPalette:              $darkPal,
                ),
                actorUserId: 7,
                ip:          '10.0.0.5',
                ua:          'TestSuite-F116',
            );

            $this->assert($saved->darkSyncEnabled === false, 'Entkoppelter Dunkel-Modus bleibt gespeichert');
            $this->assert($saved->darkMood === DarkModeMood::NEUTRAL, 'Grundstimmung NEUTRAL bleibt gespeichert');
            $this->assert($saved->resolvedLightPalette()->override('bg_topbar') === '#102a43', 'Light-Topbar-Override bleibt gespeichert');
            $this->assert($saved->resolvedDarkPalette()->override('border_color') === '#3f3f46', 'Dark-Border-Override bleibt gespeichert');
            $this->assert($pdo->settings['appearance.custom_primary_color'] === '#0284c7', 'Legacy-Key custom_primary_color bleibt synchronisiert');
            $this->assert(count($audits) === 1 && $audits[0]->action === 'appearance.settings.updated', 'Audit-Log dokumentiert Studio-Update');

            // Branding-Block in appearance.json darf durch ColorSchemeService nicht verloren gehen
            $cachedJson = json_decode((string) file_get_contents($cacheFile), true);
            $this->assert(($cachedJson['branding']['app_name'] ?? '') === 'MusterPortal', 'ColorSchemeService bewahrt branding-Block in appearance.json');

            // 3. JSON-Export & -Import-Roundtrip
            $exported = $service->exportCustomPaletteJson();
            $imported = ColorSchemeService::parseImportedPaletteJson($exported);
            $this->assert($imported['dark_sync_enabled'] === false, 'JSON-Import stellt dark_sync_enabled exakt wieder her');
            $this->assert($imported['dark_mood'] === DarkModeMood::NEUTRAL, 'JSON-Import stellt dark_mood exakt wieder her');
            $this->assert($imported['light']->override('bg_topbar') === '#102a43', 'JSON-Import stellt Light-Override exakt wieder her');
            $this->assert($imported['dark']->bgSurface === '#1b1d22', 'JSON-Import stellt Dark-Surface exakt wieder her');

            // 4. Ungültiger JSON-Import wird strikt abgelehnt
            $rejected = false;
            try {
                ColorSchemeService::parseImportedPaletteJson('{"light":{"core":{"primary":"not-hex"}}}');
            } catch (ValidationException) {
                $rejected = true;
            }
            $this->assert($rejected, 'Ungültiges Import-JSON wirft ValidationException');
        } finally {
            @unlink($cacheFile);
            @unlink($cssFile);
            @rmdir($tmpDir);
        }
    }

    private function testSvgSanitizerSecurityAndAllowlist(): void
    {
        $validSvg = '<svg viewBox="0 0 100 40"><defs><linearGradient id="g1"><stop offset="0%" stop-color="#2563eb"/><stop offset="100%" stop-color="#1d4ed8"/></linearGradient></defs><rect width="100" height="40" fill="url(#g1)"/><text x="10" y="25">Acme</text></svg>';
        $clean = SvgSanitizer::sanitize($validSvg);
        $this->assert(str_contains($clean, 'xmlns="http://www.w3.org/2000/svg"'), 'SvgSanitizer ergänzt fehlenden Standard-Namespace');
        $this->assert(str_contains($clean, 'url(#g1)'), 'SvgSanitizer erlaubt lokale Fragment-Referenzen (#g1)');
        $this->assert(str_contains($clean, '>Acme<'), 'SvgSanitizer bewahrt Text-Elemente');

        // XSS-Vektoren entfernen
        $maliciousSvg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)" viewBox="0 0 32 32">'
            . '<script>alert("xss")</script>'
            . '<foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><img src="x" onerror="alert(1)"/></body></foreignObject>'
            . '<a href="javascript:alert(1)"><rect width="10" height="10"/></a>'
            . '<path d="M0 0h10v10H0z" onclick="evil()" fill="url(https://evil.example/a.svg#x)"/>'
            . '<use href="https://evil.example/sprite.svg#icon"/>'
            . '</svg>';
        $sanitized = SvgSanitizer::sanitize($maliciousSvg);
        $this->assert(!stripos($sanitized, '<script'), 'SvgSanitizer entfernt <script>-Tags vollständig');
        $this->assert(!stripos($sanitized, 'foreignObject'), 'SvgSanitizer entfernt <foreignObject> vollständig');
        $this->assert(!stripos($sanitized, 'onload'), 'SvgSanitizer entfernt onload-Handler');
        $this->assert(!stripos($sanitized, 'onclick'), 'SvgSanitizer entfernt onclick-Handler');
        $this->assert(!stripos($sanitized, 'javascript:'), 'SvgSanitizer entfernt javascript:-URIs');
        $this->assert(!stripos($sanitized, 'evil.example'), 'SvgSanitizer entfernt externe href-/url()-Referenzen');
        $this->assert(str_contains($sanitized, '<path d="M0 0h10v10H0z"'), 'Sichere Geometrie bleibt nach Bereinigung erhalten');

        // Nicht wohlgeformtes XML (z. B. ungeschlossenes HTML-Tag) wird strikt abgelehnt
        $malformedRejected = false;
        try {
            SvgSanitizer::sanitize('<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><img src="x"></foreignObject></svg>');
        } catch (ValidationException) {
            $malformedRejected = true;
        }
        $this->assert($malformedRejected, 'SvgSanitizer lehnt nicht wohlgeformtes XML strikt ab');

        // XXE / DOCTYPE strikt ablehnen
        $xxeRejected = false;
        try {
            SvgSanitizer::sanitize('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg>&xxe;</svg>');
        } catch (ValidationException) {
            $xxeRejected = true;
        }
        $this->assert($xxeRejected, 'SvgSanitizer lehnt DOCTYPE/ENTITY (XXE) strikt ab');

        // NUL-Bytes ablehnen
        $nulRejected = false;
        try {
            SvgSanitizer::sanitize("<svg>\0</svg>");
        } catch (ValidationException) {
            $nulRejected = true;
        }
        $this->assert($nulRejected, 'SvgSanitizer lehnt NUL-Bytes ab');
    }

    private function testBrandingServiceUploadsValidationContainmentAndRemoval(): void
    {
        $pdo = new MockStudioPdo();
        /** @var list<RecordAuditLogDto> $audits */
        $audits = [];
        $auditRepo = new class($pdo, $audits) extends AuditLogRepository {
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

        $tmpDir      = sys_get_temp_dir() . '/sa_brand_test_' . uniqid();
        $brandingDir = $tmpDir . '/branding';
        $cacheFile   = $tmpDir . '/appearance.json';
        @mkdir($tmpDir, 0750, true);

        // 1x1 echtes PNG (base64)
        $validPngBytes = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        $validSvgBytes = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" fill="#ffffff"/><script>evil()</script></svg>';
        // Minimale gültige 1x1 ICO-Datei (22 Byte Header + 40 Byte BMP + 8 Byte Pixel/Maske)
        $validIcoBytes = "\x00\x00\x01\x00\x01\x00\x01\x01\x00\x00\x01\x00\x20\x00\x30\x00\x00\x00\x16\x00\x00\x00" . str_repeat("\x00", 48);

        $tmpPng = $tmpDir . '/upload_light.png';
        $tmpSvg = $tmpDir . '/upload_dark.svg';
        $tmpIco = $tmpDir . '/upload_fav.ico';
        $tmpSpoof = $tmpDir . '/spoof.png';

        file_put_contents($tmpPng, $validPngBytes);
        file_put_contents($tmpSvg, $validSvgBytes);
        file_put_contents($tmpIco, $validIcoBytes);
        file_put_contents($tmpSpoof, '<?php echo "pwned"; ?>');

        try {
            // Bestehende Farbschema-Daten in appearance.json ablegen
            file_put_contents($cacheFile, json_encode(['color_scheme' => 'teal']));

            $service = new BrandingService($pdo, $auditRepo, $this->clock, $cacheFile, $brandingDir);

            // 1. Magic-Byte-Spoofing (PHP als .png) wird VOR dem Schreiben abgelehnt
            $spoofRejected = false;
            try {
                $service->saveSettings(
                    new SaveBrandingSettingsDto(
                        appName:         'MusterPortal',
                        logoLightUpload: new UploadedFileDto('fake.png', $tmpSpoof, strlen('<?php echo "pwned"; ?>'), UPLOAD_ERR_OK),
                    ),
                    actorUserId: 1,
                );
            } catch (ValidationException $e) {
                $spoofRejected = isset($e->errors()['brand_logo_light']);
            }
            $this->assert($spoofRejected, 'Als .png getarnter PHP-Code wird über Magic-Byte-Prüfung abgelehnt');
            $this->assert(!is_file($brandingDir . '/logo-light.png'), 'Abgelehnter Upload wird nicht auf Disk geschrieben');

            // 2. Gültige Uploads (PNG Hell, SVG Dunkel inkl. Sanitizing, ICO Favicon) speichern
            $saved = $service->saveSettings(
                new SaveBrandingSettingsDto(
                    appName:         'MusterCorp ServicePortal',
                    loginTagline:    'Zentrales IT-Portal',
                    logoDisplayMode: BrandLogoDisplayMode::LOGO_ONLY,
                    showPoweredBy:   false,
                    logoLightUpload: new UploadedFileDto('brand.png', $tmpPng, strlen($validPngBytes), UPLOAD_ERR_OK),
                    logoDarkUpload:  new UploadedFileDto('brand-dark.svg', $tmpSvg, strlen($validSvgBytes), UPLOAD_ERR_OK),
                    faviconUpload:   new UploadedFileDto('fav.ico', $tmpIco, strlen($validIcoBytes), UPLOAD_ERR_OK),
                ),
                actorUserId: 9,
                ip:          '127.0.0.1',
                ua:          'TestSuite-Branding',
            );

            $this->assert($saved->appName === 'MusterCorp ServicePortal', 'App-Name gespeichert');
            $this->assert($saved->loginTagline === 'Zentrales IT-Portal', 'Login-Tagline gespeichert');
            $this->assert($saved->logoDisplayMode === BrandLogoDisplayMode::LOGO_ONLY, 'Wortmarken-Modus gespeichert');
            $this->assert($saved->showPoweredBy === true, 'Powered-by-Hinweis bleibt trotz showPoweredBy=false stets aktiv');
            $this->assert(($pdo->settings['appearance.brand_show_powered_by'] ?? '') === '1', 'DB speichert appearance.brand_show_powered_by immer als 1');
            $this->assert($saved->hasCustomLogoLight && str_starts_with($saved->logoLightUrl, '/appearance/brand-logo-light?v='), 'Helles PNG-Logo aktiv mit Cache-Busting');
            $this->assert($saved->hasCustomLogoDark && str_starts_with($saved->logoDarkUrl, '/appearance/brand-logo-dark?v='), 'Dunkles SVG-Logo aktiv mit Cache-Busting');
            $this->assert($saved->hasCustomFavicon && str_starts_with($saved->faviconUrl, '/appearance/favicon?v='), 'Eigenes ICO-Favicon aktiv');

            // Legacy-Wert '0' in DB und false im Cache dürfen Powered-by ebenfalls nicht abschalten
            $pdo->settings['appearance.brand_show_powered_by'] = '0';
            $this->assert($service->getSettings()->showPoweredBy === true, 'Legacy-DB-Wert 0 für brand_show_powered_by wird auf true erzwungen');
            $legacyCache = json_decode((string) file_get_contents($cacheFile), true);
            $legacyCache['branding']['show_powered_by'] = false;
            file_put_contents($cacheFile, json_encode($legacyCache));
            $this->assert($service->resolveLayoutData()['brandShowPoweredBy'] === true, 'Legacy-Cache-Wert show_powered_by=false wird auf true erzwungen');
            $pdo->settings['appearance.brand_show_powered_by'] = '1';

            // Gespeichertes SVG darf kein <script> mehr enthalten
            $storedSvg = (string) file_get_contents($brandingDir . '/logo-dark.svg');
            $this->assert(!stripos($storedSvg, '<script'), 'Gespeichertes SVG-Logo wurde durch SvgSanitizer bereinigt');

            // Audit-Log & Erhalt von color_scheme in appearance.json
            $this->assert(count($audits) === 1 && $audits[0]->action === 'appearance.branding.updated', 'Audit-Log dokumentiert Branding-Update');
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            $this->assert(($cached['color_scheme'] ?? '') === 'teal', 'BrandingService bewahrt color_scheme in appearance.json');
            $this->assert(BrandingService::resolveCurrentAppName($cacheFile) === 'MusterCorp ServicePortal', 'Statischer Schnellzugriff resolveCurrentAppName liest neuen Portalnamen');

            // Asset-Auflösung mit realpath()-Containment
            $lightAsset = $service->resolveAssetFile('logo_light');
            $darkAsset  = $service->resolveAssetFile('logo_dark');
            $favAsset   = $service->resolveAssetFile('favicon');
            $this->assert($lightAsset !== null && $lightAsset['mime'] === 'image/png' && $lightAsset['isSvg'] === false, 'resolveAssetFile erkennt PNG ohne SVG-Flag');
            $this->assert($darkAsset !== null && $darkAsset['mime'] === 'image/svg+xml' && $darkAsset['isSvg'] === true, 'resolveAssetFile erkennt SVG mit isSvg=true für CSP: sandbox');
            $this->assert($favAsset !== null && $favAsset['mime'] === 'image/x-icon', 'resolveAssetFile erkennt ICO');
            $this->assert($service->resolveAssetFile('../etc/passwd') === null, 'Ungültiger Asset-Slot wird abgewiesen');

            // 3. Entfernen einzelner Dateien löscht physisch
            $afterRemove = $service->saveSettings(
                new SaveBrandingSettingsDto(
                    appName:         'MusterCorp ServicePortal',
                    removeLogoLight: true,
                    removeFavicon:   true,
                ),
                actorUserId: 9,
            );
            $this->assert(!$afterRemove->hasCustomLogoLight && !is_file($brandingDir . '/logo-light.png'), 'Entferntes helles Logo wird physisch gelöscht');
            $this->assert(!$afterRemove->hasCustomFavicon && $afterRemove->faviconUrl === '/assets/favicon.svg', 'Entferntes Favicon fällt auf Standard zurück');
            $this->assert($afterRemove->hasCustomLogoDark, 'Nicht entfernte Datei (logo_dark) bleibt erhalten');

            // 4. Demo-Reset löscht alle verbleibenden Branding-Assets
            $service->resetBrandingAssets();
            $this->assert(!is_file($brandingDir . '/logo-dark.svg'), 'resetBrandingAssets entfernt verbleibende Branding-Dateien');
        } finally {
            @unlink($tmpPng);
            @unlink($tmpSvg);
            @unlink($tmpIco);
            @unlink($tmpSpoof);
            @unlink($brandingDir . '/logo-light.png');
            @unlink($brandingDir . '/logo-dark.svg');
            @unlink($brandingDir . '/favicon.ico');
            @rmdir($brandingDir);
            @unlink($cacheFile);
            @rmdir($tmpDir);
        }
    }

    private function testAppearanceControllerBrandAssetsAndMaintenanceAllowlist(): void
    {
        $tmpDir      = sys_get_temp_dir() . '/sa_ctrl_brand_' . uniqid();
        $brandingDir = $tmpDir . '/branding';
        $cacheFile   = $tmpDir . '/appearance.json';
        @mkdir($tmpDir, 0750, true);

        $validSvgBytes = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><rect width="16" height="16"/></svg>';
        $tmpSvg = $tmpDir . '/dark.svg';
        file_put_contents($tmpSvg, $validSvgBytes);

        $captured = ['path' => '', 'mime' => '', 'maxAge' => -1, 'sandbox' => false];
        Response::$inlineAssetHandler = static function (string $path, string $mime, int $maxAge, bool $sandbox) use (&$captured): never {
            $captured = ['path' => $path, 'mime' => $mime, 'maxAge' => $maxAge, 'sandbox' => $sandbox];
            throw new RuntimeException('ASSET_CAPTURED');
        };

        $flagTmp = sys_get_temp_dir() . '/sa_maint_brand_' . uniqid() . '.flag';
        file_put_contents($flagTmp, '{"reason":"test"}');

        try {
            $pdo = new MockStudioPdo();
            $brandingService = new BrandingService($pdo, null, $this->clock, $cacheFile, $brandingDir);
            $brandingService->saveSettings(
                new SaveBrandingSettingsDto(
                    appName:        'BrandTest',
                    logoDarkUpload: new UploadedFileDto('dark.svg', $tmpSvg, strlen($validSvgBytes), UPLOAD_ERR_OK),
                ),
                actorUserId: 1,
            );

            $ctrl = new AppearanceController(brandingService: $brandingService);
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI']    = '/appearance/brand-logo-dark?v=12345';
            $_GET                      = ['v' => '12345'];
            try {
                $ctrl->serveBrandLogoDark(new Request());
            } catch (RuntimeException $e) {
                $this->assert($e->getMessage() === 'ASSET_CAPTURED', 'Response::inlineAsset wurde aufgerufen');
            }
            $this->assert($captured['mime'] === 'image/svg+xml', 'SVG-Asset liefert image/svg+xml');
            $this->assert($captured['sandbox'] === true, 'SVG-Asset erzwingt Content-Security-Policy: sandbox');
            $this->assert($captured['maxAge'] === 31536000, 'Mit ?v= wird 1-Jahr-Cache gesetzt');

            // Wartungsmodus-Freigabe für alle 3 Branding-Endpunkte
            $_SESSION = [];
            $mw = new MaintenanceModeMiddleware($flagTmp);
            foreach (['/appearance/brand-logo-light', '/appearance/brand-logo-dark', '/appearance/favicon'] as $path) {
                $_SERVER['REQUEST_URI'] = $path;
                $_GET = [];
                $this->assert($mw->isAllowed(new Request()), "MaintenanceModeMiddleware erlaubt {$path}");
            }
        } finally {
            Response::$inlineAssetHandler = null;
            $_GET = [];
            @unlink($flagTmp);
            @unlink($tmpSvg);
            @unlink($brandingDir . '/logo-dark.svg');
            @rmdir($brandingDir);
            @unlink($cacheFile);
            @rmdir($tmpDir);
        }
    }

    private function testSystemSettingsControllerStudioV2ExportAndBranding(): void
    {
        $pdo = new MockStudioPdo();
        $tmpDir = sys_get_temp_dir() . '/sa_sysctrl_f116_' . uniqid();
        @mkdir($tmpDir, 0750, true);
        $cacheFile   = $tmpDir . '/appearance.json';
        $cssFile     = $tmpDir . '/custom-scheme.css';
        $brandingDir = $tmpDir . '/branding';

        Response::$redirectHandler = static function (string $url, int $statusCode = 302): never {
            throw new HttpRedirectException($url, $statusCode);
        };

        $exported = ['content' => '', 'filename' => '', 'mime' => ''];
        Response::$downloadContentHandler = static function (string $content, string $filename, string $mime) use (&$exported): never {
            $exported = ['content' => $content, 'filename' => $filename, 'mime' => $mime];
            throw new RuntimeException('DOWNLOAD_CAPTURED');
        };

        try {
            $colorSvc = new ColorSchemeService($pdo, null, $this->clock, $cacheFile, $cssFile);
            $brandSvc = new BrandingService($pdo, null, $this->clock, $cacheFile, $brandingDir);
            $ctrl = new SystemSettingsController(colorSchemeService: $colorSvc, brandingService: $brandSvc);

            Session::set('user_id', 1);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI']    = '/admin/settings/appearance';
            $_POST = [
                'palette_studio_v2'                => '1',
                'color_scheme'                     => 'custom',
                'dark_sync_enabled'                => '0',
                'dark_mood'                        => 'neutral',
                'light_primary'                    => '#0f766e',
                'light_text_on_primary'            => '#ffffff',
                'light_bg_body'                    => '#f5f5f4',
                'light_bg_surface'                 => '#ffffff',
                'light_text_main'                  => '#1c1917',
                'light_bg_sidebar'                 => '#142624',
                'light_text_sidebar_main'          => '#f0fdfa',
                'light_override_enabled_bg_topbar' => '1',
                'light_override_bg_topbar'         => '#0f292e',
                'dark_primary'                     => '#2dd4bf',
                'dark_text_on_primary'             => '#042f2e',
                'dark_bg_body'                     => '#121316',
                'dark_bg_surface'                  => '#1b1d22',
                'dark_text_main'                   => '#f4f4f5',
                'dark_bg_sidebar'                  => '#0c0d10',
                'dark_text_sidebar_main'           => '#f0fdfa',
            ];

            $redirectUrl = '';
            try {
                $ctrl->saveAppearance(new Request());
            } catch (HttpRedirectException $r) {
                $redirectUrl = $r->url;
            }
            $this->assert($redirectUrl === '/admin/settings/platform?tab=appearance', 'saveAppearance v2 leitet zurück auf appearance-Tab');
            $loaded = $colorSvc->getSettings();
            $this->assert($loaded->colorScheme === ColorScheme::CUSTOM, 'v2-Studio speichert CUSTOM');
            $this->assert($loaded->darkSyncEnabled === false && $loaded->darkMood === DarkModeMood::NEUTRAL, 'v2-Studio speichert Entkopplung & Neutral-Mood');
            $this->assert($loaded->resolvedLightPalette()->override('bg_topbar') === '#0f292e', 'v2-Studio speichert Topbar-Override');
            $this->assert($loaded->resolvedDarkPalette()->bgSurface === '#1b1d22', 'v2-Studio speichert eigenständige Dunkel-Kartenfläche');

            // JSON-Export testen
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI']    = '/admin/settings/appearance/export';
            try {
                $ctrl->exportAppearanceJson(new Request());
            } catch (RuntimeException $e) {
                $this->assert($e->getMessage() === 'DOWNLOAD_CAPTURED', 'exportAppearanceJson nutzt Response::downloadContent');
            }
            $this->assert($exported['filename'] === 'serviceanker-corporate-design.json', 'JSON-Export setzt Dateinamen');
            $this->assert(str_contains($exported['content'], '"bg_topbar": "#0f292e"'), 'JSON-Export enthält gespeicherten Topbar-Override');

            // Branding-Speichern testen
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI']    = '/admin/settings/branding';
            $_POST = [
                'brand_name'            => 'Nordlicht Desk',
                'brand_tagline'         => 'Internes Serviceportal',
                'brand_logo_display'    => 'logo_only',
                'brand_show_powered_by' => '0',
            ];
            $_FILES = [];
            $brandRedirect = '';
            try {
                $ctrl->saveBranding(new Request());
            } catch (HttpRedirectException $r) {
                $brandRedirect = $r->url;
            }
            $this->assert($brandRedirect === '/admin/settings/platform?tab=appearance', 'saveBranding leitet auf appearance-Tab weiter');
            $bLoaded = $brandSvc->getSettings();
            $this->assert($bLoaded->appName === 'Nordlicht Desk', 'saveBranding persistiert App-Namen');
            $this->assert($bLoaded->loginTagline === 'Internes Serviceportal', 'saveBranding persistiert Tagline');
            $this->assert($bLoaded->logoDisplayMode === BrandLogoDisplayMode::LOGO_ONLY, 'saveBranding persistiert Logo-Darstellungsmodus');
            $this->assert($bLoaded->showPoweredBy === true, 'saveBranding erzwingt dauerhaft aktiven Powered-by-Footer-Hinweis trotz POST=0');
        } finally {
            Response::$redirectHandler = null;
            Response::$downloadContentHandler = null;
            $_POST = [];
            $_FILES = [];
            @unlink($cacheFile);
            @unlink($cssFile);
            @rmdir($brandingDir);
            @rmdir($tmpDir);
        }
    }

    private function testWhiteLabelingLayoutAndServiceIntegration(): void
    {
        $rootDir = dirname(__DIR__, 2);

        // TOTP-URI mit explizitem und Default-Issuer
        $totp = (new \ReflectionClass(TotpService::class))->newInstanceWithoutConstructor();
        $customUri = $totp->generateOtpAuthUri('max', 'JBSWY3DPEHPK3PXP', 'AcmePortal');
        $this->assert(str_contains($customUri, 'issuer=AcmePortal'), 'TotpService übernimmt expliziten Issuer');
        $defaultUri = $totp->generateOtpAuthUri('max', 'JBSWY3DPEHPK3PXP');
        $this->assert(str_starts_with($defaultUri, 'otpauth://totp/'), 'TotpService erzeugt gültige OTP-URI mit dynamischem Default-Issuer');

        // CSS-Tokens & Views strukturell prüfen
        $mainCss = (string) file_get_contents($rootDir . '/public/assets/css/main.css');
        $this->assert(str_contains($mainCss, '--bg-topbar: var(--bg-surface);'), 'main.css definiert optionales --bg-topbar-Token');
        $this->assert(str_contains($mainCss, '--border-topbar: var(--border-color);'), 'main.css definiert optionales --border-topbar-Token');
        $this->assert(str_contains($mainCss, '--text-topbar: var(--text-main);'), 'main.css definiert optionales --text-topbar-Token');
        $this->assert(str_contains($mainCss, '.brand-logo-for-light-sidebar'), 'main.css enthält automatische Hell-/Dunkel-Sidebar-Logo-Umschaltung');
        $this->assert(str_contains($mainCss, '.auth-logo-for-dark'), 'main.css enthält automatische Hell-/Dunkel-Auth-Logo-Umschaltung');

        $platformView = (string) file_get_contents($rootDir . '/views/admin/settings/platform.php');
        $this->assert(str_contains($platformView, 'id="form-branding-settings"'), 'platform.php enthält Markenidentitäts-Karte');
        $this->assert(str_contains($platformView, 'name="palette_studio_v2"'), 'platform.php enthält Corporate-Design-Studio v2');
        $this->assert(str_contains($platformView, 'data-studio-preview="') && str_contains($platformView, "foreach (['light', 'dark'] as \$pvMode)"), 'platform.php enthält Mini-UI-Vorschau für Hell und Dunkel');

        $sidebarView = (string) file_get_contents($rootDir . '/views/partials/sidebar.php');
        $this->assert(str_contains($sidebarView, 'brand-logo-collapsed'), 'sidebar.php unterstützt Favicon-Fallback im eingeklappten Zustand');

        $loginView = (string) file_get_contents($rootDir . '/views/auth/login.php');
        $this->assert(str_contains($loginView, 'auth-tagline'), 'login.php rendert optionalen Login-Untertitel');

        $appLayout = (string) file_get_contents($rootDir . '/views/layouts/app.php');
        $guestLayout = (string) file_get_contents($rootDir . '/views/layouts/guest.php');
        $this->assert(
            str_contains($appLayout, 'if ($brandHasCustomAppName):') && !str_contains($appLayout, '$brandHasCustomAppName && $brandShowPoweredBy'),
            'layouts/app.php zeigt Powered by ServiceAnker bei eigenem Portalnamen immer an'
        );
        $this->assert(
            str_contains($guestLayout, 'if ($brandHasCustomAppName):') && !str_contains($guestLayout, '$brandHasCustomAppName && $brandShowPoweredBy'),
            'layouts/guest.php zeigt Powered by ServiceAnker bei eigenem Portalnamen immer an'
        );
        $this->assert(
            str_contains($platformView, 'id="brand-powered-by-locked-card"') && !str_contains($platformView, 'name="brand_show_powered_by"'),
            'platform.php stellt Powered by ServiceAnker als dauerhaft aktive, gesperrte Statuskarte dar'
        );
    }

    private function testBrandingDisabledInDemoMode(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $origDemoEnv = getenv('APP_DEMO_MODE');
        $hadDemoEnvArray = array_key_exists('APP_DEMO_MODE', $_ENV);
        $origDemoEnvArray = $_ENV['APP_DEMO_MODE'] ?? null;
        $savedServer = $_SERVER;

        $tmpDir      = sys_get_temp_dir() . '/sa_branding_demo_' . bin2hex(random_bytes(4));
        $cacheFile   = $tmpDir . '/appearance.json';
        $brandingDir = $tmpDir . '/branding';
        $uploadTmp   = $tmpDir . '/evil.svg';
        mkdir($tmpDir, 0750, true);
        file_put_contents($uploadTmp, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>');

        try {
            // Demo-Modus aktivieren
            putenv('APP_DEMO_MODE=true');
            $_ENV['APP_DEMO_MODE'] = 'true';

            // 1. DemoMode & DemoModeRestrictionMiddleware blockieren POST /admin/settings/branding (HTTP 403),
            //    während das Corporate-Design-Studio (POST /admin/settings/appearance) testbar bleibt
            $this->assert(
                DemoMode::isBlockedIntegrationRequest('POST', '/admin/settings/branding'),
                'DemoMode blockiert POST /admin/settings/branding zum Schutz vor Defacing'
            );
            $this->assert(
                !DemoMode::isBlockedIntegrationRequest('POST', '/admin/settings/appearance'),
                'DemoMode lässt POST /admin/settings/appearance (Farbschema-Studio) weiterhin zu'
            );

            $abortedStatus = 0;
            Response::$jsonHandler = static function (array $payload, int $status) use (&$abortedStatus): never {
                $abortedStatus = $status;
                throw new RuntimeException('DEMO_ABORT_CAPTURED');
            };
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI']    = '/admin/settings/branding';
            $_SERVER['HTTP_ACCEPT']    = 'application/json';

            $mw = new DemoModeRestrictionMiddleware();
            $mwBlocked = false;
            try {
                $mw->handle(new Request(), static fn(): bool => true);
            } catch (RuntimeException $e) {
                $mwBlocked = ($e->getMessage() === 'DEMO_ABORT_CAPTURED');
            }
            $this->assert($mwBlocked && $abortedStatus === 403, 'DemoModeRestrictionMiddleware weist POST /admin/settings/branding mit HTTP 403 ab');
            Response::$jsonHandler = null;

            // 2. BrandingService::saveSettings() wirft fail-closed ValidationException ohne DB-/Datei-Schreibzugriff
            $pdo = new MockStudioPdo();
            $brandSvc = new BrandingService($pdo, null, $this->clock, $cacheFile, $brandingDir);
            $serviceBlocked = false;
            try {
                $brandSvc->saveSettings(
                    dto: new SaveBrandingSettingsDto(
                        appName: 'Defaced Portal',
                        loginTagline: 'Hacked',
                        logoDisplayMode: BrandLogoDisplayMode::LOGO_ONLY,
                        showPoweredBy: false,
                        logoLightUpload: new UploadedFileDto(
                            originalName: 'evil.svg',
                            tmpPath: $uploadTmp,
                            sizeBytes: (int) filesize($uploadTmp),
                            errorCode: UPLOAD_ERR_OK,
                        ),
                    ),
                    actorUserId: 1,
                );
            } catch (ValidationException $e) {
                $serviceBlocked = str_contains($e->getMessage(), 'Demo-Modus');
            }
            $this->assert($serviceBlocked, 'BrandingService::saveSettings() blockiert Änderungen im Demo-Modus fail-closed');
            $this->assert($pdo->settings === [], 'BrandingService schreibt im Demo-Modus keine Settings in die Datenbank');
            $this->assert(!is_file($cacheFile), 'BrandingService legt im Demo-Modus keinen appearance.json-Cache an');
            $this->assert(!is_dir($brandingDir), 'BrandingService schreibt im Demo-Modus keine Upload-Dateien auf Disk');

            // 3. SystemSettingsController::saveBranding() weist direkt ab, setzt Error-Flash und mutiert nichts
            Response::$redirectHandler = static function (string $url): never {
                throw new HttpRedirectException($url);
            };
            $ctrl = new SystemSettingsController(brandingService: $brandSvc);
            Session::set('user_id', 1);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI']    = '/admin/settings/branding';
            unset($_SERVER['HTTP_ACCEPT']);
            $_POST = [
                'brand_name'            => 'Defaced Controller',
                'brand_tagline'         => 'Spam',
                'brand_logo_display'    => 'logo_only',
                'brand_show_powered_by' => '0',
            ];
            $_FILES = [];

            $redirectUrl = '';
            try {
                $ctrl->saveBranding(new Request());
            } catch (HttpRedirectException $r) {
                $redirectUrl = $r->url;
            }
            $this->assert($redirectUrl === '/admin/settings/platform?tab=appearance', 'SystemSettingsController::saveBranding() leitet im Demo-Modus auf appearance-Tab zurück');
            $this->assert($pdo->settings === [], 'SystemSettingsController::saveBranding() persistiert im Demo-Modus keine Änderungen');
            $errorFlash = Session::getFlash('error');
            $this->assert(is_string($errorFlash) && $errorFlash !== '', 'SystemSettingsController::saveBranding() setzt eine lokalisierte Demo-Fehlermeldung');

            // 4. View-Rendering in Demo-Modus vs. Normalbetrieb prüfen
            $renderPlatform = static function (bool $demoFlag) use ($rootDir): string {
                $activeTab             = 'appearance';
                $isDemoMode            = $demoFlag;
                $moduleStatuses        = [];
                $pendingModuleRequests = [];
                $moduleRequestsHistory = [];
                $dashboardWidgets      = [];
                $appearanceSettings    = null;
                $brandingSettings      = new \App\DTOs\BrandingSettingsDto();
                $colorSchemeCases      = ColorScheme::cases();
                $darkModeMoodCases     = DarkModeMood::cases();
                $brandLogoDisplayCases = BrandLogoDisplayMode::cases();
                $studioPresets         = [];
                $localizationSettings  = null;
                $localeCoverageStats   = [];
                $docVisibilityItems    = [];
                $currentUserId         = 1;

                ob_start();
                require $rootDir . '/views/admin/settings/platform.php';
                return (string) ob_get_clean();
            };

            $demoHtml = $renderPlatform(true);
            $this->assert(str_contains($demoHtml, 'id="branding-demo-locked-badge"'), 'platform.php zeigt im Demo-Modus Sperr-Badge für Markenidentität');
            $this->assert(str_contains($demoHtml, 'id="branding-demo-locked-notice"'), 'platform.php zeigt im Demo-Modus Hinweis-Banner zum Defacing-Schutz');
            $this->assert(str_contains($demoHtml, 'data-demo-locked="1"'), 'platform.php markiert #form-branding-settings mit data-demo-locked="1"');
            $this->assert(str_contains($demoHtml, '<fieldset class="branding-demo-fieldset" disabled>'), 'platform.php sperrt alle Formularfelder der Markenidentität per disabled-Fieldset');
            $this->assert(str_contains($demoHtml, 'id="btn-save-branding" disabled'), 'platform.php deaktiviert den Speichern-Button der Markenidentität im Demo-Modus');
            $this->assert(str_contains($demoHtml, 'id="btn-save-appearance"') && !str_contains($demoHtml, 'id="btn-save-appearance" disabled'), 'platform.php belässt den Speichern-Button des Farbschema-Studios im Demo-Modus aktiv');

            // 5. Normalbetrieb wiederherstellen und prüfen, dass keine Demo-Sperre gerendert wird
            putenv('APP_DEMO_MODE=false');
            $_ENV['APP_DEMO_MODE'] = 'false';
            $normalHtml = $renderPlatform(false);
            $this->assert(!str_contains($normalHtml, 'id="branding-demo-locked-badge"'), 'platform.php zeigt im Normalbetrieb kein Demo-Sperr-Badge');
            $this->assert(!str_contains($normalHtml, 'id="branding-demo-locked-notice"'), 'platform.php zeigt im Normalbetrieb keinen Demo-Sperrhinweis');
            $this->assert(!str_contains($normalHtml, 'data-demo-locked="1"'), 'platform.php setzt im Normalbetrieb kein data-demo-locked="1"');
            $this->assert(!str_contains($normalHtml, 'id="btn-save-branding" disabled'), 'platform.php belässt #btn-save-branding im Normalbetrieb aktiv');

            // 6. Frontend-JS-Guard prüfen
            $adminSettingsJs = (string) file_get_contents($rootDir . '/public/assets/js/modules/admin_settings.js');
            $this->assert(
                str_contains($adminSettingsJs, "brandForm.dataset.demoLocked === '1'"),
                'admin_settings.js deaktiviert Branding-Interaktionen bei data-demo-locked="1"'
            );
        } finally {
            Response::$redirectHandler = null;
            Response::$jsonHandler = null;
            $_SERVER = $savedServer;
            $_POST = [];
            $_FILES = [];

            if ($origDemoEnv === false) {
                putenv('APP_DEMO_MODE');
            } else {
                putenv("APP_DEMO_MODE={$origDemoEnv}");
            }
            if ($hadDemoEnvArray) {
                $_ENV['APP_DEMO_MODE'] = $origDemoEnvArray;
            } else {
                unset($_ENV['APP_DEMO_MODE']);
            }

            @unlink($uploadTmp);
            @unlink($cacheFile);
            @rmdir($brandingDir);
            @rmdir($tmpDir);
        }
    }
}

final class MockStudioPdo extends PDO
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
        return new MockStudioStmt($this->settings);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new MockStudioPreparedStmt($this);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return '1';
    }
}

final class MockStudioStmt extends PDOStatement
{
    /** @var list<array{setting_key: string, setting_value: string}> */
    private array $rows = [];
    private int $idx = 0;

    /** @param array<string, string> $settings */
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

final class MockStudioPreparedStmt extends PDOStatement
{
    public function __construct(private MockStudioPdo $pdo)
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
    (new CorporateDesignStudioAndBrandingTest())->runAll();
}
