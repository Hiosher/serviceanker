<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\AppearanceSettingsDto;
use App\DTOs\CustomModePaletteDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveAppearanceSettingsDto;
use App\Enums\ColorScheme;
use App\Enums\DarkModeMood;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Verwaltet das globale Corporate-Design-Studio (Hell & Dunkel) der ServiceAnker-Instanz (F-062 / F-116).
 *
 * - Persistiert Einstellungen revisionssicher in `system_settings` (`appearance.*`) und `audit_logs`.
 * - Unterstützt getrennte Hell- und Dunkel-Paletten mit je 7 direkt sichtbaren Kernfarben sowie 20 optionalen
 *   Feintuning-Overrides (inkl. Topbar-Tokens), 3 Dunkel-Grundstimmungen (`DarkModeMood`), automatischer
 *   Dunkel-Synchronisation (mit Entkopplung bei manueller Bearbeitung) und 5-Punkte-WCAG-2.1-Kontrastprüfung
 *   je Modus gegen die realen Flächen.
 * - Hält Legacy-Schlüssel (`appearance.custom_*`) für volle Abwärtskompatibilität synchron.
 * - Synchronisiert `storage/appearance.json` (unter Erhalt der Branding-Metadaten) und
 *   `storage/appearance/custom-scheme.css` atomar außerhalb des schreibgeschützten `public/`-Verzeichnisses.
 */
final class ColorSchemeService
{
    public const CACHE_RELATIVE_PATH      = 'storage/appearance.json';
    public const CUSTOM_CSS_RELATIVE_PATH = 'storage/appearance/custom-scheme.css';
    public const CUSTOM_CSS_URL           = '/appearance/custom-scheme.css';
    public const PALETTE_SCHEMA_VERSION   = 2;
    public const MAX_IMPORT_JSON_BYTES    = 65_536;

    public const DEFAULT_PRIMARY_COLOR         = '#2563eb';
    public const DEFAULT_SIDEBAR_COLOR         = '#0f172a';
    public const DEFAULT_TEXT_MAIN_COLOR       = '#0f172a';
    public const DEFAULT_TEXT_SIDEBAR_COLOR    = '#f8fafc';
    public const DEFAULT_TEXT_ON_PRIMARY_COLOR = '#ffffff';
    public const DEFAULT_LIGHT_BG_BODY         = '#f1f5f9';
    public const DEFAULT_LIGHT_BG_SURFACE      = '#ffffff';

    private ClockInterface $clock;
    private ?PDO $pdo = null;
    private ?AuditLogRepository $auditLogRepository = null;
    private DateTimeZone $utc;
    private string $cacheFilePath;
    private string $customCssFilePath;

    public function __construct(
        ?PDO $pdo = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ClockInterface $clock = null,
        ?string $cacheFilePath = null,
        ?string $customCssFilePath = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
        $this->utc   = new DateTimeZone('UTC');

        $rootDir = dirname(__DIR__, 2);
        $this->cacheFilePath     = $cacheFilePath ?? ($rootDir . '/' . self::CACHE_RELATIVE_PATH);
        $this->customCssFilePath = $customCssFilePath ?? ($rootDir . '/' . self::CUSTOM_CSS_RELATIVE_PATH);

        if ($pdo !== null) {
            $this->pdo = $pdo;
        } else {
            try {
                $this->pdo = Database::getConnection();
            } catch (Throwable) {
                $this->pdo = null;
            }
        }

        if ($auditLogRepository !== null) {
            $this->auditLogRepository = $auditLogRepository;
        } elseif ($this->pdo !== null) {
            $this->auditLogRepository = new AuditLogRepository($this->pdo);
        }
    }

    // =========================================================================
    // 1. KONFIGURATION LADEN, SPEICHERN & LAYOUT-AUFLÖSUNG
    // =========================================================================

    /**
     * Lädt die aktuellen Farbschema- und Corporate-Design-Studio-Einstellungen inklusive
     * aufgelöster Hell-/Dunkel-Tokens und 5-Punkte-WCAG-2.1-Kontrastwerte je Modus.
     */
    public function getSettings(): AppearanceSettingsDto
    {
        $schemeValue    = ColorScheme::BLUE->value;
        $primaryHex     = self::DEFAULT_PRIMARY_COLOR;
        $sidebarHex     = self::DEFAULT_SIDEBAR_COLOR;
        $textMainHex    = self::DEFAULT_TEXT_MAIN_COLOR;
        $textSidebarHex = self::DEFAULT_TEXT_SIDEBAR_COLOR;
        $textOnPrimary  = self::DEFAULT_TEXT_ON_PRIMARY_COLOR;
        $rawPaletteJson = null;

        $loadedFromDb = false;

        if ($this->pdo !== null) {
            try {
                $stmt = $this->pdo->query(
                    "SELECT `setting_key`, `setting_value` FROM `system_settings` WHERE `setting_key` IN (
                        'appearance.color_scheme',
                        'appearance.custom_primary_color',
                        'appearance.custom_sidebar_color',
                        'appearance.custom_text_main_color',
                        'appearance.custom_text_sidebar_color',
                        'appearance.custom_text_on_primary_color',
                        'appearance.custom_palette_json'
                    )"
                );
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $loadedFromDb = true;
                        $key = (string) ($row['setting_key'] ?? '');
                        $val = trim((string) ($row['setting_value'] ?? ''));
                        if ($key === 'appearance.color_scheme' && $val !== '') {
                            $schemeValue = $val;
                        } elseif ($key === 'appearance.custom_primary_color' && self::isValidHexColor($val)) {
                            $primaryHex = strtolower($val);
                        } elseif ($key === 'appearance.custom_sidebar_color' && self::isValidHexColor($val)) {
                            $sidebarHex = strtolower($val);
                        } elseif ($key === 'appearance.custom_text_main_color' && self::isValidHexColor($val)) {
                            $textMainHex = strtolower($val);
                        } elseif ($key === 'appearance.custom_text_sidebar_color' && self::isValidHexColor($val)) {
                            $textSidebarHex = strtolower($val);
                        } elseif ($key === 'appearance.custom_text_on_primary_color' && self::isValidHexColor($val)) {
                            $textOnPrimary = strtolower($val);
                        } elseif ($key === 'appearance.custom_palette_json' && $val !== '') {
                            $rawPaletteJson = $val;
                        }
                    }
                }
            } catch (Throwable) {
                // Fallback auf Cache oder Standardwerte
            }
        }

        if (!$loadedFromDb && is_file($this->cacheFilePath)) {
            $cached = @json_decode((string) file_get_contents($this->cacheFilePath), true);
            if (is_array($cached)) {
                if (isset($cached['color_scheme']) && is_string($cached['color_scheme'])) {
                    $schemeValue = $cached['color_scheme'];
                }
                if (isset($cached['custom_primary_color']) && is_string($cached['custom_primary_color']) && self::isValidHexColor($cached['custom_primary_color'])) {
                    $primaryHex = strtolower($cached['custom_primary_color']);
                }
                if (isset($cached['custom_sidebar_color']) && is_string($cached['custom_sidebar_color']) && self::isValidHexColor($cached['custom_sidebar_color'])) {
                    $sidebarHex = strtolower($cached['custom_sidebar_color']);
                }
                if (isset($cached['custom_text_main_color']) && is_string($cached['custom_text_main_color']) && self::isValidHexColor($cached['custom_text_main_color'])) {
                    $textMainHex = strtolower($cached['custom_text_main_color']);
                }
                if (isset($cached['custom_text_sidebar_color']) && is_string($cached['custom_text_sidebar_color']) && self::isValidHexColor($cached['custom_text_sidebar_color'])) {
                    $textSidebarHex = strtolower($cached['custom_text_sidebar_color']);
                }
                if (isset($cached['custom_text_on_primary_color']) && is_string($cached['custom_text_on_primary_color']) && self::isValidHexColor($cached['custom_text_on_primary_color'])) {
                    $textOnPrimary = strtolower($cached['custom_text_on_primary_color']);
                }
                if (isset($cached['custom_palette']) && is_array($cached['custom_palette'])) {
                    $encoded = json_encode($cached['custom_palette']);
                    if (is_string($encoded)) {
                        $rawPaletteJson = $encoded;
                    }
                }
            }
        }

        $scheme = ColorScheme::tryFrom($schemeValue) ?? ColorScheme::BLUE;

        $darkSyncEnabled = true;
        $darkMood        = DarkModeMood::SLATE;
        $lightPalette    = new CustomModePaletteDto(
            primary:         $primaryHex,
            textOnPrimary:   $textOnPrimary,
            bgBody:          self::DEFAULT_LIGHT_BG_BODY,
            bgSurface:       self::DEFAULT_LIGHT_BG_SURFACE,
            textMain:        $textMainHex,
            bgSidebar:       $sidebarHex,
            textSidebarMain: $textSidebarHex,
            overrides:       CustomModePaletteDto::emptyOverrides(),
        );
        $darkPalette = self::deriveDarkPaletteFromLight($lightPalette, $darkMood);

        if ($rawPaletteJson !== null) {
            $parsed = self::decodePaletteArraySafe($rawPaletteJson, $lightPalette);
            if ($parsed !== null) {
                $darkSyncEnabled = $parsed['dark_sync_enabled'];
                $darkMood        = $parsed['dark_mood'];
                $lightPalette    = $parsed['light'];
                $darkPalette     = $darkSyncEnabled
                    ? self::deriveDarkPaletteFromLight($lightPalette, $darkMood)
                    : $parsed['dark'];
            }
        }

        return $this->buildSettingsDto($scheme, $lightPalette, $darkPalette, $darkSyncEnabled, $darkMood);
    }

    /**
     * Speichert das globale Farbschema inkl. Hell-/Dunkel-Paletten & Feintuning atomar in `system_settings`,
     * schreibt einen Audit-Log-Eintrag und aktualisiert `storage/appearance.json` sowie `storage/appearance/custom-scheme.css`.
     *
     * @throws ValidationException
     */
    public function saveSettings(
        SaveAppearanceSettingsDto $dto,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null,
    ): AppearanceSettingsDto {
        $errors = [];

        $darkMood        = $dto->darkMood ?? DarkModeMood::SLATE;
        $darkSyncEnabled = $dto->darkSyncEnabled ?? ($dto->darkPalette === null);

        if ($dto->lightPalette !== null) {
            $lightPalette = $this->validateAndNormalizeModePalette($dto->lightPalette, 'light', $errors);
        } else {
            // Abwärtskompatibler Legacy-5-Felder-Pfad (F-062)
            $primaryHex       = self::prependHashIfNeeded($dto->customPrimaryColor);
            $sidebarHex       = self::prependHashIfNeeded($dto->customSidebarColor);
            $textMainHex      = self::prependHashIfNeeded($dto->customTextMainColor);
            $textSidebarHex   = self::prependHashIfNeeded($dto->customTextSidebarColor);
            $textOnPrimaryHex = self::prependHashIfNeeded($dto->customTextOnPrimaryColor);

            if (!self::isValidHexColor($primaryHex)) {
                $errors['custom_primary_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Primärfarbe an (z. B. #2563eb).';
            }
            if (!self::isValidHexColor($sidebarHex)) {
                $errors['custom_sidebar_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Sidebar-Farbe an (z. B. #0f172a).';
            }
            if (!self::isValidHexColor($textMainHex)) {
                $errors['custom_text_main_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Haupttextfarbe an (z. B. #0f172a).';
            }
            if (!self::isValidHexColor($textSidebarHex)) {
                $errors['custom_text_sidebar_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Sidebar-Schriftfarbe an (z. B. #f8fafc).';
            }
            if (!self::isValidHexColor($textOnPrimaryHex)) {
                $errors['custom_text_on_primary_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Button-Schriftfarbe an (z. B. #ffffff).';
            }

            $lightPalette = new CustomModePaletteDto(
                primary:         $primaryHex,
                textOnPrimary:   $textOnPrimaryHex,
                bgBody:          self::DEFAULT_LIGHT_BG_BODY,
                bgSurface:       self::DEFAULT_LIGHT_BG_SURFACE,
                textMain:        $textMainHex,
                bgSidebar:       $sidebarHex,
                textSidebarMain: $textSidebarHex,
                overrides:       CustomModePaletteDto::emptyOverrides(),
            );
        }

        if ($darkSyncEnabled || $dto->darkPalette === null) {
            $darkPalette = $errors === []
                ? self::deriveDarkPaletteFromLight($lightPalette, $darkMood)
                : CustomModePaletteDto::defaultDark();
        } else {
            $darkPalette = $this->validateAndNormalizeModePalette($dto->darkPalette, 'dark', $errors);
        }

        if ($errors !== []) {
            throw new ValidationException('Ungültige Farbwerte in der Erscheinungsbild-Konfiguration.', $errors);
        }

        $oldDto = $this->getSettings();
        $nowStr = $this->clock->now()->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $palettePayload = self::serializePalettePayload($lightPalette, $darkPalette, $darkSyncEnabled, $darkMood);
        $paletteJson    = json_encode($palettePayload, JSON_UNESCAPED_SLASHES) ?: '{}';

        $pairs = [
            'appearance.color_scheme'                 => $dto->colorScheme->value,
            'appearance.custom_primary_color'         => $lightPalette->primary,
            'appearance.custom_sidebar_color'         => $lightPalette->bgSidebar,
            'appearance.custom_text_main_color'       => $lightPalette->textMain,
            'appearance.custom_text_sidebar_color'    => $lightPalette->textSidebarMain,
            'appearance.custom_text_on_primary_color' => $lightPalette->textOnPrimary,
            'appearance.custom_palette_json'          => $paletteJson,
        ];

        if ($this->pdo !== null) {
            $ownTx = !$this->pdo->inTransaction();
            if ($ownTx) {
                $this->pdo->beginTransaction();
            }

            try {
                foreach ($pairs as $key => $val) {
                    $checkStmt = $this->pdo->prepare('SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key');
                    $checkStmt->execute([':key' => $key]);
                    if (((int) $checkStmt->fetchColumn()) > 0) {
                        $upd = $this->pdo->prepare(
                            'UPDATE `system_settings` SET `setting_value` = :val, `updated_at` = :updated_at WHERE `setting_key` = :key'
                        );
                        $upd->execute([':val' => $val, ':updated_at' => $nowStr, ':key' => $key]);
                    } else {
                        $ins = $this->pdo->prepare(
                            'INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`) VALUES (:key, :val, :created_at, :updated_at)'
                        );
                        $ins->execute([':key' => $key, ':val' => $val, ':created_at' => $nowStr, ':updated_at' => $nowStr]);
                    }
                }

                if ($this->auditLogRepository !== null) {
                    $this->auditLogRepository->record(new RecordAuditLogDto(
                        actorUserId: $actorUserId > 0 ? $actorUserId : null,
                        entityType:  'system_settings',
                        entityId:    0,
                        action:      'appearance.settings.updated',
                        oldValues:   [
                            'color_scheme'                 => $oldDto->colorScheme->value,
                            'custom_primary_color'         => $oldDto->customPrimaryColor,
                            'custom_sidebar_color'         => $oldDto->customSidebarColor,
                            'custom_text_main_color'       => $oldDto->customTextMainColor,
                            'custom_text_sidebar_color'    => $oldDto->customTextSidebarColor,
                            'custom_text_on_primary_color' => $oldDto->customTextOnPrimaryColor,
                            'dark_sync_enabled'            => $oldDto->darkSyncEnabled,
                            'dark_mood'                    => $oldDto->darkMood->value,
                            'light_override_count'         => $oldDto->resolvedLightPalette()->activeOverrideCount(),
                            'dark_override_count'          => $oldDto->resolvedDarkPalette()->activeOverrideCount(),
                        ],
                        newValues:   [
                            'color_scheme'                 => $dto->colorScheme->value,
                            'custom_primary_color'         => $lightPalette->primary,
                            'custom_sidebar_color'         => $lightPalette->bgSidebar,
                            'custom_text_main_color'       => $lightPalette->textMain,
                            'custom_text_sidebar_color'    => $lightPalette->textSidebarMain,
                            'custom_text_on_primary_color' => $lightPalette->textOnPrimary,
                            'dark_sync_enabled'            => $darkSyncEnabled,
                            'dark_mood'                    => $darkMood->value,
                            'light_override_count'         => $lightPalette->activeOverrideCount(),
                            'dark_override_count'          => $darkPalette->activeOverrideCount(),
                        ],
                        ipAddress:   $ip,
                        userAgent:   $ua,
                    ));
                }

                if ($ownTx) {
                    $this->pdo->commit();
                }
            } catch (Throwable $e) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }

        $this->writeRuntimeArtifacts($dto->colorScheme, $lightPalette, $darkPalette, $darkSyncEnabled, $darkMood, $nowStr);

        return $this->buildSettingsDto($dto->colorScheme, $lightPalette, $darkPalette, $darkSyncEnabled, $darkMood);
    }

    /**
     * Schneller Layout-Resolver für `App\Core\View` (nutzt `storage/appearance.json` mit DB-Fallback).
     *
     * @return array{colorScheme: string, customCssVersion: string, sidebarIsLightLightMode: bool, sidebarIsLightDarkMode: bool}
     */
    public function resolveLayoutData(): array
    {
        if (is_file($this->cacheFilePath)) {
            $cached = @json_decode((string) file_get_contents($this->cacheFilePath), true);
            if (is_array($cached) && isset($cached['color_scheme']) && is_string($cached['color_scheme'])) {
                $scheme = ColorScheme::tryFrom($cached['color_scheme']) ?? ColorScheme::BLUE;
                [$lightSidebarLight, $darkSidebarLight] = $this->resolveSidebarLightnessFlags($scheme, $cached);
                return [
                    'colorScheme'             => $scheme->value,
                    'customCssVersion'        => $this->resolveCustomCssVersion(),
                    'sidebarIsLightLightMode' => $lightSidebarLight,
                    'sidebarIsLightDarkMode'  => $darkSidebarLight,
                ];
            }
        }

        $dto = $this->getSettings();
        $lightSidebarHex = $dto->colorScheme->isCustom()
            ? $dto->resolvedLightPalette()->bgSidebar
            : $dto->colorScheme->studioPreset()['light']['bg_sidebar'];
        $darkSidebarHex = $dto->colorScheme->isCustom()
            ? $dto->resolvedDarkPalette()->bgSidebar
            : $dto->colorScheme->studioPreset()['dark']['bg_sidebar'];

        return [
            'colorScheme'             => $dto->colorScheme->value,
            'customCssVersion'        => $this->resolveCustomCssVersion(),
            'sidebarIsLightLightMode' => self::calculateRelativeLuminance($lightSidebarHex) > 0.32,
            'sidebarIsLightDarkMode'  => self::calculateRelativeLuminance($darkSidebarHex) > 0.32,
        ];
    }

    /**
     * Liefert das generierte Corporate-Design-Stylesheet aus `storage/appearance/custom-scheme.css`.
     */
    public function getCustomSchemeCss(): string
    {
        if (is_file($this->customCssFilePath) && is_readable($this->customCssFilePath)) {
            $content = @file_get_contents($this->customCssFilePath);
            if (is_string($content) && trim($content) !== '') {
                return $content;
            }
        }

        $dto = $this->getSettings();
        $css = self::generateCustomSchemeCssFromPalettes(
            $dto->resolvedLightPalette(),
            $dto->resolvedDarkPalette(),
        );

        $this->writeFileAtomically($this->customCssFilePath, $css);

        return $css;
    }

    /**
     * Exportiert das aktive Custom-Farbkonzept (Hell & Dunkel inkl. Feintuning) als sauberes JSON-Dokument (F-116).
     */
    public function exportCustomPaletteJson(): string
    {
        $dto = $this->getSettings();
        $payload = self::serializePalettePayload(
            $dto->resolvedLightPalette(),
            $dto->resolvedDarkPalette(),
            $dto->darkSyncEnabled,
            $dto->darkMood,
        );
        $payload['format']      = 'serviceanker-corporate-design';
        $payload['exported_at'] = $this->clock->now()->setTimezone($this->utc)->format('c');

        return (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /**
     * Validiert ein importiertes Corporate-Design-JSON strikt gegen Schema, Größen- und Hex-Allowlist (F-116).
     *
     * @return array{
     *   dark_sync_enabled: bool,
     *   dark_mood: DarkModeMood,
     *   light: CustomModePaletteDto,
     *   dark: CustomModePaletteDto
     * }
     * @throws ValidationException
     */
    public static function parseImportedPaletteJson(string $rawJson): array
    {
        if (trim($rawJson) === '' || strlen($rawJson) > self::MAX_IMPORT_JSON_BYTES) {
            throw new ValidationException('Die importierte Corporate-Design-JSON-Datei ist leer oder überschreitet das Größenlimit (64 KB).');
        }

        $decoded = json_decode($rawJson, true, 16);
        if (!is_array($decoded)) {
            throw new ValidationException('Die importierte Datei enthält kein gültiges JSON-Format.');
        }

        if (!isset($decoded['light']) || !is_array($decoded['light']) || !isset($decoded['light']['core']) || !is_array($decoded['light']['core'])) {
            throw new ValidationException('Die JSON-Datei enthält keine gültige Hell-Modus-Konfiguration (`light.core`).');
        }

        $moodRaw = is_string($decoded['dark_mood'] ?? null) ? $decoded['dark_mood'] : DarkModeMood::SLATE->value;
        $darkMood = DarkModeMood::tryFrom($moodRaw) ?? DarkModeMood::SLATE;
        $darkSync = isset($decoded['dark_sync_enabled']) ? (bool) $decoded['dark_sync_enabled'] : false;

        $light = self::parseStrictModeArray($decoded['light'], 'light');
        if ($darkSync || !isset($decoded['dark']) || !is_array($decoded['dark']) || !isset($decoded['dark']['core'])) {
            $dark = self::deriveDarkPaletteFromLight($light, $darkMood);
        } else {
            $dark = self::parseStrictModeArray($decoded['dark'], 'dark');
        }

        return [
            'dark_sync_enabled' => $darkSync,
            'dark_mood'         => $darkMood,
            'light'             => $light,
            'dark'              => $dark,
        ];
    }

    // =========================================================================
    // 2. DUNKEL-MODUS-ABLEITUNG, DESIGN-TOKEN-ENGINE & 5-PUNKTE-WCAG
    // =========================================================================

    /**
     * Leitet aus einer Hell-Palette eine harmonische, kontraststarke Dunkel-Palette
     * entsprechend der gewählten Grundstimmung (`neutral`, `slate`, `tinted`) ab (F-116).
     */
    public static function deriveDarkPaletteFromLight(
        CustomModePaletteDto $light,
        DarkModeMood $mood = DarkModeMood::SLATE,
    ): CustomModePaletteDto {
        $pHex = self::normalizeHex($light->primary, self::DEFAULT_PRIMARY_COLOR);
        $sHex = self::normalizeHex($light->bgSidebar, self::DEFAULT_SIDEBAR_COLOR);
        $tMainHex = self::normalizeHex($light->textMain, self::DEFAULT_TEXT_MAIN_COLOR);
        $tSidebarHex = self::normalizeHex($light->textSidebarMain, self::DEFAULT_TEXT_SIDEBAR_COLOR);
        $tOnPrimaryHex = self::normalizeHex($light->textOnPrimary, self::DEFAULT_TEXT_ON_PRIMARY_COLOR);

        $sidebarIsLight = self::calculateRelativeLuminance($sHex) > 0.32;

        if ($mood === DarkModeMood::NEUTRAL) {
            $darkBgBody    = '#121316';
            $darkBgSurface = '#1b1d22';
            $darkTextMain  = '#f4f4f5';
            $darkSidebar   = $sidebarIsLight
                ? '#0c0d10'
                : self::mixColors('#0c0d10', $sHex, 0.35);
        } elseif ($mood === DarkModeMood::TINTED) {
            $darkBgBody    = self::mixColors('#0e1116', $pHex, 0.08);
            $darkBgSurface = self::mixColors('#191e26', $pHex, 0.11);
            $darkTextMain  = self::mixColors('#f4f6f9', $pHex, 0.06);
            $darkSidebar   = $sidebarIsLight
                ? self::mixColors('#090c11', $pHex, 0.12)
                : self::mixColors('#090c11', $sHex, 0.55);
        } else {
            // Tief-Schiefer (Standard)
            $darkBgBody    = '#0f172a';
            $darkBgSurface = '#1e293b';
            $darkTextMain  = (self::calculateContrastRatio($tMainHex, '#1e293b') >= 7.0)
                ? $tMainHex
                : self::mixColors('#f1f5f9', $tMainHex, 0.12);
            $darkSidebar   = $sidebarIsLight
                ? self::mixColors('#090d16', $sHex, 0.25)
                : self::adjustBrightness($sHex, -6);
        }

        // Akzentfarbe für dunkle Kartenflächen aufhellen, damit Links/Buttons klar lesbar bleiben
        $darkPrimary = self::mixColors($pHex, '#ffffff', 0.20);
        if (self::calculateContrastRatio($darkPrimary, $darkBgSurface) < 3.5) {
            $darkPrimary = self::mixColors($pHex, '#ffffff', 0.36);
        }

        $darkTextOnPrimary = self::calculateContrastRatio($darkPrimary, $tOnPrimaryHex) >= 3.0
            ? $tOnPrimaryHex
            : (self::calculateContrastRatio($darkPrimary, '#ffffff') >= self::calculateContrastRatio($darkPrimary, '#0f172a')
                ? '#ffffff'
                : '#0f172a');

        $darkTextSidebarMain = self::calculateContrastRatio($darkSidebar, $tSidebarHex) >= 4.5
            ? $tSidebarHex
            : (self::calculateContrastRatio($darkSidebar, '#f8fafc') >= self::calculateContrastRatio($darkSidebar, '#0f172a')
                ? '#f8fafc'
                : '#0f172a');

        return new CustomModePaletteDto(
            primary:         $darkPrimary,
            textOnPrimary:   $darkTextOnPrimary,
            bgBody:          $darkBgBody,
            bgSurface:       $darkBgSurface,
            textMain:        $darkTextMain,
            bgSidebar:       $darkSidebar,
            textSidebarMain: $darkTextSidebarMain,
            overrides:       CustomModePaletteDto::emptyOverrides(),
        );
    }

    /**
     * Berechnet sämtliche 29 CSS Custom Properties (27 konfigurierbare + 2 abgeleitete Hilfs-Tokens)
     * und die 5-Punkte-WCAG-2.1-Kontrastwerte für eine einzelne Modus-Palette (Hell oder Dunkel).
     *
     * @return array{
     *   tokens: array<string, string>,
     *   auto_tokens: array<string, string>,
     *   contrast: array<string, array{ratio: float, min: float, passed: bool, fg: string, bg: string}>
     * }
     */
    public static function resolveModeTokens(CustomModePaletteDto $palette, bool $isDark): array
    {
        $primary       = self::normalizeHex($palette->primary, $isDark ? '#3b82f6' : self::DEFAULT_PRIMARY_COLOR);
        $textOnPrimary = self::normalizeHex($palette->textOnPrimary, self::DEFAULT_TEXT_ON_PRIMARY_COLOR);
        $bgBody        = self::normalizeHex($palette->bgBody, $isDark ? '#0f172a' : self::DEFAULT_LIGHT_BG_BODY);
        $bgSurface     = self::normalizeHex($palette->bgSurface, $isDark ? '#1e293b' : self::DEFAULT_LIGHT_BG_SURFACE);
        $textMain      = self::normalizeHex($palette->textMain, $isDark ? '#f1f5f9' : self::DEFAULT_TEXT_MAIN_COLOR);
        $bgSidebar     = self::normalizeHex($palette->bgSidebar, $isDark ? '#090d16' : self::DEFAULT_SIDEBAR_COLOR);
        $textSidebar   = self::normalizeHex($palette->textSidebarMain, self::DEFAULT_TEXT_SIDEBAR_COLOR);

        $sidebarIsLight = self::calculateRelativeLuminance($bgSidebar) > 0.32;

        if ($isDark) {
            $autoBgElevated     = self::mixColors($bgSurface, '#ffffff', 0.07);
            $autoBgHover        = self::mixColors($bgSurface, '#ffffff', 0.09);
            $autoBgStripe       = self::mixColors($bgSurface, $bgBody, 0.38);
            $autoBorderColor    = self::mixColors($bgSurface, '#ffffff', 0.14);
            $autoBgInput        = self::mixColors($bgBody, $bgSurface, 0.25);
            $autoBgDisabled     = self::mixColors($bgBody, $bgSurface, 0.45);
            $autoBorderInput    = self::mixColors($bgSurface, '#ffffff', 0.22);
            $autoBorderInputHov = self::mixColors($bgSurface, '#ffffff', 0.35);
            $autoTextSecondary  = self::mixColors($textMain, $bgSurface, 0.18);
            $autoTextMuted      = self::mixColors($textMain, $bgSurface, 0.40);
            $autoSidebarElev    = $sidebarIsLight ? self::adjustBrightness($bgSidebar, -7) : self::mixColors($bgSidebar, '#ffffff', 0.08);
            $autoBorderSidebar  = $sidebarIsLight ? self::adjustBrightness($bgSidebar, -14) : self::mixColors($bgSidebar, '#ffffff', 0.15);
            $autoSidebarMuted   = self::mixColors($bgSidebar, $textSidebar, 0.64);
            $autoPrimaryHover   = self::adjustBrightness($primary, -12);
            $autoPrimaryLight   = self::mixColors($bgSurface, $primary, 0.20);
            $autoPrimarySubtle  = self::mixColors($bgSurface, $primary, 0.12);
            $autoPrimaryBorder  = self::mixColors($bgSurface, $primary, 0.38);
            $autoPrimaryStrong  = self::mixColors($primary, '#ffffff', 0.48);
        } else {
            $autoBgElevated     = self::mixColors($bgSurface, $bgBody, 0.45);
            $autoBgHover        = self::mixColors($bgSurface, $bgBody, 0.55);
            $autoBgStripe       = self::mixColors($bgSurface, $bgBody, 0.28);
            $autoBorderColor    = self::mixColors($bgSurface, $textMain, 0.13);
            $autoBgInput        = self::mixColors($bgSurface, $bgBody, 0.40);
            $autoBgDisabled     = self::mixColors($bgBody, $textMain, 0.04);
            $autoBorderInput    = self::mixColors($bgSurface, $textMain, 0.22);
            $autoBorderInputHov = self::mixColors($bgSurface, $textMain, 0.38);
            $autoTextSecondary  = self::mixColors($textMain, $bgSurface, 0.20);
            $autoTextMuted      = self::mixColors($textMain, $bgSurface, 0.42);
            $autoSidebarElev    = $sidebarIsLight ? self::adjustBrightness($bgSidebar, -7) : self::adjustBrightness($bgSidebar, 10);
            $autoBorderSidebar  = $sidebarIsLight ? self::adjustBrightness($bgSidebar, -14) : self::adjustBrightness($bgSidebar, 18);
            $autoSidebarMuted   = self::mixColors($bgSidebar, $textSidebar, 0.65);
            $autoPrimaryHover   = self::adjustBrightness($primary, -14);
            $autoPrimaryLight   = self::mixColors($bgSurface, $primary, 0.16);
            $autoPrimarySubtle  = self::mixColors($bgSurface, $primary, 0.08);
            $autoPrimaryBorder  = self::mixColors($bgSurface, $primary, 0.30);
            $autoPrimaryStrong  = self::adjustBrightness($primary, -26);
        }

        // Topbar-Auto-Werte erben standardmäßig von Kartenfläche/Rahmen/Haupttext;
        // wird nur --bg-topbar überschrieben, passt sich --text-topbar automatisch kontraststark an.
        $effectiveBorderColor = self::pickOverride($palette, 'border_color', $autoBorderColor);
        $effectiveBgTopbar    = self::pickOverride($palette, 'bg_topbar', $bgSurface);
        $autoBorderTopbar     = ($palette->override('bg_topbar') !== null)
            ? (self::calculateRelativeLuminance($effectiveBgTopbar) > 0.32
                ? self::adjustBrightness($effectiveBgTopbar, -12)
                : self::mixColors($effectiveBgTopbar, '#ffffff', 0.16))
            : $effectiveBorderColor;
        $autoTextTopbar = (self::calculateContrastRatio($textMain, $effectiveBgTopbar) >= 4.5)
            ? $textMain
            : (self::calculateContrastRatio('#f8fafc', $effectiveBgTopbar) >= self::calculateContrastRatio('#0f172a', $effectiveBgTopbar)
                ? '#f8fafc'
                : '#0f172a');

        $autoMap = [
            '--bg-surface-elevated' => $autoBgElevated,
            '--bg-surface-hover'    => $autoBgHover,
            '--bg-surface-stripe'   => $autoBgStripe,
            '--border-color'        => $autoBorderColor,
            '--bg-input'            => $autoBgInput,
            '--border-input'        => $autoBorderInput,
            '--border-input-hover'  => $autoBorderInputHov,
            '--text-secondary'      => $autoTextSecondary,
            '--text-muted'          => $autoTextMuted,
            '--text-sidebar-muted'  => $autoSidebarMuted,
            '--bg-sidebar-elevated' => $autoSidebarElev,
            '--border-sidebar'      => $autoBorderSidebar,
            '--bg-topbar'           => $bgSurface,
            '--border-topbar'       => $autoBorderTopbar,
            '--text-topbar'         => $autoTextTopbar,
            '--primary-hover'       => $autoPrimaryHover,
            '--primary-light'       => $autoPrimaryLight,
            '--primary-subtle'      => $autoPrimarySubtle,
            '--primary-border'      => $autoPrimaryBorder,
            '--primary-text-strong' => $autoPrimaryStrong,
        ];

        $effectiveTextSecondary = self::pickOverride($palette, 'text_secondary', $autoTextSecondary);
        $effectiveTextTopbar    = self::pickOverride($palette, 'text_topbar', $autoTextTopbar);
        $effectiveTextTopbarMuted = self::mixColors($effectiveBgTopbar, $effectiveTextTopbar, 0.62);

        $tokens = [
            '--bg-body'             => $bgBody,
            '--bg-surface'          => $bgSurface,
            '--bg-surface-elevated' => self::pickOverride($palette, 'bg_surface_elevated', $autoBgElevated),
            '--bg-surface-hover'    => self::pickOverride($palette, 'bg_surface_hover', $autoBgHover),
            '--bg-surface-stripe'   => self::pickOverride($palette, 'bg_surface_stripe', $autoBgStripe),
            '--bg-input'            => self::pickOverride($palette, 'bg_input', $autoBgInput),
            '--bg-disabled'         => $autoBgDisabled,
            '--border-color'        => $effectiveBorderColor,
            '--border-input'        => self::pickOverride($palette, 'border_input', $autoBorderInput),
            '--border-input-hover'  => self::pickOverride($palette, 'border_input_hover', $autoBorderInputHov),
            '--primary'             => $primary,
            '--primary-hover'       => self::pickOverride($palette, 'primary_hover', $autoPrimaryHover),
            '--primary-light'       => self::pickOverride($palette, 'primary_light', $autoPrimaryLight),
            '--primary-subtle'      => self::pickOverride($palette, 'primary_subtle', $autoPrimarySubtle),
            '--primary-border'      => self::pickOverride($palette, 'primary_border', $autoPrimaryBorder),
            '--primary-text-strong' => self::pickOverride($palette, 'primary_text_strong', $autoPrimaryStrong),
            '--text-on-primary'     => $textOnPrimary,
            '--text-main'           => $textMain,
            '--text-secondary'      => $effectiveTextSecondary,
            '--text-muted'          => self::pickOverride($palette, 'text_muted', $autoTextMuted),
            '--bg-sidebar'          => $bgSidebar,
            '--bg-sidebar-elevated' => self::pickOverride($palette, 'bg_sidebar_elevated', $autoSidebarElev),
            '--border-sidebar'      => self::pickOverride($palette, 'border_sidebar', $autoBorderSidebar),
            '--text-sidebar-main'   => $textSidebar,
            '--text-sidebar-muted'  => self::pickOverride($palette, 'text_sidebar_muted', $autoSidebarMuted),
            '--bg-topbar'           => $effectiveBgTopbar,
            '--border-topbar'       => self::pickOverride($palette, 'border_topbar', $autoBorderTopbar),
            '--text-topbar'         => $effectiveTextTopbar,
            '--text-topbar-muted'   => $effectiveTextTopbarMuted,
        ];

        $textMainRatio      = round(self::calculateContrastRatio($textMain, $bgSurface), 2);
        $textSecondaryRatio = round(self::calculateContrastRatio($effectiveTextSecondary, $bgSurface), 2);
        $sidebarRatio       = round(self::calculateContrastRatio($textSidebar, $bgSidebar), 2);
        $primaryRatio       = round(self::calculateContrastRatio($textOnPrimary, $primary), 2);
        $topbarRatio        = round(self::calculateContrastRatio($effectiveTextTopbar, $effectiveBgTopbar), 2);

        $contrast = [
            'text_main' => [
                'ratio'  => $textMainRatio,
                'min'    => 4.5,
                'passed' => $textMainRatio >= 4.5,
                'fg'     => $textMain,
                'bg'     => $bgSurface,
            ],
            'text_secondary' => [
                'ratio'  => $textSecondaryRatio,
                'min'    => 4.5,
                'passed' => $textSecondaryRatio >= 4.5,
                'fg'     => $effectiveTextSecondary,
                'bg'     => $bgSurface,
            ],
            'sidebar' => [
                'ratio'  => $sidebarRatio,
                'min'    => 4.5,
                'passed' => $sidebarRatio >= 4.5,
                'fg'     => $textSidebar,
                'bg'     => $bgSidebar,
            ],
            'primary' => [
                'ratio'  => $primaryRatio,
                'min'    => 3.0,
                'passed' => $primaryRatio >= 3.0,
                'fg'     => $textOnPrimary,
                'bg'     => $primary,
            ],
            'topbar' => [
                'ratio'  => $topbarRatio,
                'min'    => 4.5,
                'passed' => $topbarRatio >= 4.5,
                'fg'     => $effectiveTextTopbar,
                'bg'     => $effectiveBgTopbar,
            ],
        ];

        return [
            'tokens'      => $tokens,
            'auto_tokens' => $autoMap,
            'contrast'    => $contrast,
        ];
    }

    /**
     * Berechnet beide Modi (Hell & Dunkel) vollständig aus zwei `CustomModePaletteDto`-Instanzen (F-116).
     *
     * @return array{
     *   light: array<string, string>,
     *   dark: array<string, string>,
     *   light_auto: array<string, string>,
     *   dark_auto: array<string, string>,
     *   light_contrast: array<string, array{ratio: float, min: float, passed: bool, fg: string, bg: string}>,
     *   dark_contrast: array<string, array{ratio: float, min: float, passed: bool, fg: string, bg: string}>
     * }
     */
    public static function computePaletteTokens(CustomModePaletteDto $light, CustomModePaletteDto $dark): array
    {
        $resolvedLight = self::resolveModeTokens($light, false);
        $resolvedDark  = self::resolveModeTokens($dark, true);

        return [
            'light'          => $resolvedLight['tokens'],
            'dark'           => $resolvedDark['tokens'],
            'light_auto'     => $resolvedLight['auto_tokens'],
            'dark_auto'      => $resolvedDark['auto_tokens'],
            'light_contrast' => $resolvedLight['contrast'],
            'dark_contrast'  => $resolvedDark['contrast'],
        ];
    }

    /**
     * Empfiehlt optimale WCAG-konforme Schriftfarben passend zu Primär- und Sidebar-Hintergrundfarben (F-062).
     *
     * @return array{text_main: string, text_sidebar: string, text_on_primary: string}
     */
    public static function suggestOptimalTextColors(
        string $primaryHex,
        string $sidebarHex,
        string $surfaceHex = '#ffffff',
    ): array {
        $primaryHex = self::normalizeHex($primaryHex, self::DEFAULT_PRIMARY_COLOR);
        $sidebarHex = self::normalizeHex($sidebarHex, self::DEFAULT_SIDEBAR_COLOR);
        $surfaceHex = self::normalizeHex($surfaceHex, '#ffffff');

        $surfaceIsLight = self::calculateRelativeLuminance($surfaceHex) > 0.32;
        if ($surfaceIsLight) {
            $textMain = self::mixColors('#0f172a', $sidebarHex, 0.35);
            if (self::calculateContrastRatio($textMain, $surfaceHex) < 10.0) {
                $textMain = '#0f172a';
            }
        } else {
            $textMain = self::mixColors('#f8fafc', $primaryHex, 0.06);
            if (self::calculateContrastRatio($textMain, $surfaceHex) < 10.0) {
                $textMain = '#f8fafc';
            }
        }

        $sidebarLum  = self::calculateRelativeLuminance($sidebarHex);
        $textSidebar = ($sidebarLum > 0.32) ? '#0f172a' : '#f8fafc';

        $contrastWhite = self::calculateContrastRatio($primaryHex, '#ffffff');
        $contrastDark  = self::calculateContrastRatio($primaryHex, '#0f172a');
        $textOnPrimary = ($contrastWhite >= 3.0 || $contrastWhite >= $contrastDark) ? '#ffffff' : '#0f172a';

        return [
            'text_main'       => $textMain,
            'text_sidebar'    => $textSidebar,
            'text_on_primary' => $textOnPrimary,
        ];
    }

    /**
     * Abwärtskompatible Berechnungsfunktion für F-062-Aufrufer (5 Hell-Parameter → Hell-/Dunkel-Tokens + Kontrast).
     *
     * @return array{
     *   light: array<string, string>,
     *   dark: array<string, string>,
     *   contrast: array{
     *     primary_ratio: float,
     *     sidebar_ratio: float,
     *     text_main_ratio: float,
     *     wcag_primary_passed: bool,
     *     wcag_sidebar_passed: bool,
     *     wcag_text_main_passed: bool,
     *     text_on_primary: string,
     *     text_on_sidebar: string,
     *     text_main: string
     *   }
     * }
     */
    public static function computeDerivedTokens(
        string $primaryHex,
        string $sidebarHex,
        ?string $textMainHex = null,
        ?string $textSidebarHex = null,
        ?string $textOnPrimaryHex = null,
    ): array {
        $primaryHex = self::normalizeHex($primaryHex, self::DEFAULT_PRIMARY_COLOR);
        $sidebarHex = self::normalizeHex($sidebarHex, self::DEFAULT_SIDEBAR_COLOR);
        $optimal    = self::suggestOptimalTextColors($primaryHex, $sidebarHex);

        $textMain = ($textMainHex !== null && trim($textMainHex) !== '')
            ? self::normalizeHex($textMainHex, $optimal['text_main'])
            : $optimal['text_main'];

        $textSidebarMain = ($textSidebarHex !== null && trim($textSidebarHex) !== '')
            ? self::normalizeHex($textSidebarHex, $optimal['text_sidebar'])
            : $optimal['text_sidebar'];

        $textOnPrimary = ($textOnPrimaryHex !== null && trim($textOnPrimaryHex) !== '')
            ? self::normalizeHex($textOnPrimaryHex, $optimal['text_on_primary'])
            : $optimal['text_on_primary'];

        $lightPalette = new CustomModePaletteDto(
            primary:         $primaryHex,
            textOnPrimary:   $textOnPrimary,
            bgBody:          self::DEFAULT_LIGHT_BG_BODY,
            bgSurface:       self::DEFAULT_LIGHT_BG_SURFACE,
            textMain:        $textMain,
            bgSidebar:       $sidebarHex,
            textSidebarMain: $textSidebarMain,
            overrides:       CustomModePaletteDto::emptyOverrides(),
        );
        $darkPalette = self::deriveDarkPaletteFromLight($lightPalette, DarkModeMood::SLATE);
        $computed    = self::computePaletteTokens($lightPalette, $darkPalette);
        $lc          = $computed['light_contrast'];

        return [
            'light'    => $computed['light'],
            'dark'     => $computed['dark'],
            'contrast' => [
                'primary_ratio'         => $lc['primary']['ratio'],
                'sidebar_ratio'         => $lc['sidebar']['ratio'],
                'text_main_ratio'       => $lc['text_main']['ratio'],
                'wcag_primary_passed'   => $lc['primary']['passed'],
                'wcag_sidebar_passed'   => $lc['sidebar']['passed'],
                'wcag_text_main_passed' => $lc['text_main']['passed'],
                'text_on_primary'       => $textOnPrimary,
                'text_on_sidebar'       => $textSidebarMain,
                'text_main'             => $textMain,
            ],
        ];
    }

    /**
     * Erzeugt das vollständige `custom-scheme.css` aus getrennten Hell- und Dunkel-Paletten (F-116).
     */
    public static function generateCustomSchemeCssFromPalettes(
        CustomModePaletteDto $light,
        CustomModePaletteDto $dark,
    ): string {
        $computed = self::computePaletteTokens($light, $dark);

        $lightLines = [];
        foreach ($computed['light'] as $prop => $val) {
            $lightLines[] = "    {$prop}: {$val};";
        }
        $lightBlock = implode("\n", $lightLines);

        $darkLines = [];
        foreach ($computed['dark'] as $prop => $val) {
            $darkLines[] = "    {$prop}: {$val};";
        }
        $darkBlock = implode("\n", $darkLines);

        $darkMediaLines = [];
        foreach ($computed['dark'] as $prop => $val) {
            $darkMediaLines[] = "        {$prop}: {$val};";
        }
        $darkMediaBlock = implode("\n", $darkMediaLines);

        return <<<CSS
/**
 * Automatisch generiertes Corporate-Design-Stylesheet (F-062 / F-116).
 * Wird durch App\\Services\\ColorSchemeService beim Speichern in den Systemeinstellungen aktualisiert.
 */
:root {
    --swatch-custom-primary: {$computed['light']['--primary']};
    --swatch-custom-sidebar: {$computed['light']['--bg-sidebar']};
    --swatch-custom-text: {$computed['light']['--text-main']};
    --swatch-custom-sidebar-text: {$computed['light']['--text-sidebar-main']};
    --swatch-custom-on-primary: {$computed['light']['--text-on-primary']};
}

html[data-color-scheme="custom"] {
{$lightBlock}
}

html[data-color-scheme="custom"][data-theme="dark"] {
{$darkBlock}
}

@media (prefers-color-scheme: dark) {
    html[data-color-scheme="custom"]:not([data-theme="light"]) {
{$darkMediaBlock}
    }
}
CSS . "\n";
    }

    /**
     * Abwärtskompatibler CSS-Generator für 5 Hell-Farbwerte (F-062).
     */
    public static function generateCustomSchemeCss(
        string $primaryHex,
        string $sidebarHex,
        ?string $textMainHex = null,
        ?string $textSidebarHex = null,
        ?string $textOnPrimaryHex = null,
    ): string {
        $optimal = self::suggestOptimalTextColors($primaryHex, $sidebarHex);
        $light = new CustomModePaletteDto(
            primary:         self::normalizeHex($primaryHex, self::DEFAULT_PRIMARY_COLOR),
            textOnPrimary:   ($textOnPrimaryHex !== null && trim($textOnPrimaryHex) !== '') ? self::normalizeHex($textOnPrimaryHex, $optimal['text_on_primary']) : $optimal['text_on_primary'],
            bgBody:          self::DEFAULT_LIGHT_BG_BODY,
            bgSurface:       self::DEFAULT_LIGHT_BG_SURFACE,
            textMain:        ($textMainHex !== null && trim($textMainHex) !== '') ? self::normalizeHex($textMainHex, $optimal['text_main']) : $optimal['text_main'],
            bgSidebar:       self::normalizeHex($sidebarHex, self::DEFAULT_SIDEBAR_COLOR),
            textSidebarMain: ($textSidebarHex !== null && trim($textSidebarHex) !== '') ? self::normalizeHex($textSidebarHex, $optimal['text_sidebar']) : $optimal['text_sidebar'],
            overrides:       CustomModePaletteDto::emptyOverrides(),
        );
        $dark = self::deriveDarkPaletteFromLight($light, DarkModeMood::SLATE);

        return self::generateCustomSchemeCssFromPalettes($light, $dark);
    }

    /**
     * Berechnet das WCAG-2.1-Kontrastverhältnis (1.0 bis 21.0) zwischen zwei Hex-Farben.
     */
    public static function calculateContrastRatio(string $hex1, string $hex2): float
    {
        $l1 = self::calculateRelativeLuminance($hex1);
        $l2 = self::calculateRelativeLuminance($hex2);

        $lighter = max($l1, $l2);
        $darker  = min($l1, $l2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * Berechnet die relative Luminanz einer Hex-Farbe gemäß WCAG 2.1.
     */
    public static function calculateRelativeLuminance(string $hex): float
    {
        [$r, $g, $b] = self::hexToRgb($hex);

        $channels = [$r / 255.0, $g / 255.0, $b / 255.0];
        foreach ($channels as $i => $val) {
            $channels[$i] = ($val <= 0.03928)
                ? ($val / 12.92)
                : (($val + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    public static function isValidHexColor(string $value): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', trim($value));
    }

    // =========================================================================
    // 3. INTERNE VALIDIERUNG, FARBMATHEMATIK & LAUFZEIT-ARTEFAKTE
    // =========================================================================

    /**
     * @param array<string, string> $errors
     */
    private function validateAndNormalizeModePalette(
        CustomModePaletteDto $palette,
        string $modePrefix,
        array &$errors,
    ): CustomModePaletteDto {
        $coreRaw = $palette->coreMap();
        $coreNormalized = [];
        foreach (CustomModePaletteDto::CORE_KEYS as $key) {
            $val = self::prependHashIfNeeded((string) ($coreRaw[$key] ?? ''));
            if (!self::isValidHexColor($val)) {
                $errors["{$modePrefix}_{$key}"] = "Bitte gib einen gültigen 6-stelligen Hex-Farbwert für {$modePrefix}.{$key} an (z. B. #2563eb).";
            }
            $coreNormalized[$key] = $val;
        }

        $overridesNormalized = CustomModePaletteDto::emptyOverrides();
        foreach (CustomModePaletteDto::OVERRIDE_KEYS as $key) {
            $rawOverride = $palette->override($key);
            if ($rawOverride === null) {
                $overridesNormalized[$key] = null;
                continue;
            }
            $val = self::prependHashIfNeeded($rawOverride);
            if (!self::isValidHexColor($val)) {
                $errors["{$modePrefix}_override_{$key}"] = "Bitte gib einen gültigen 6-stelligen Hex-Farbwert für das Feintuning-Feld {$modePrefix}.{$key} an.";
                $overridesNormalized[$key] = null;
                continue;
            }
            $overridesNormalized[$key] = $val;
        }

        return new CustomModePaletteDto(
            primary:         $coreNormalized['primary'],
            textOnPrimary:   $coreNormalized['text_on_primary'],
            bgBody:          $coreNormalized['bg_body'],
            bgSurface:       $coreNormalized['bg_surface'],
            textMain:        $coreNormalized['text_main'],
            bgSidebar:       $coreNormalized['bg_sidebar'],
            textSidebarMain: $coreNormalized['text_sidebar_main'],
            overrides:       $overridesNormalized,
        );
    }

    /**
     * @param array<string, mixed> $modeData
     * @throws ValidationException
     */
    private static function parseStrictModeArray(array $modeData, string $modeLabel): CustomModePaletteDto
    {
        $coreData = is_array($modeData['core'] ?? null) ? $modeData['core'] : [];
        $normalizedCore = [];
        foreach (CustomModePaletteDto::CORE_KEYS as $key) {
            $val = self::prependHashIfNeeded((string) ($coreData[$key] ?? ''));
            if (!self::isValidHexColor($val)) {
                throw new ValidationException("Ungültiger Hex-Farbwert im Import für {$modeLabel}.core.{$key}.");
            }
            $normalizedCore[$key] = $val;
        }

        $overrideData = is_array($modeData['overrides'] ?? null) ? $modeData['overrides'] : [];
        $normalizedOverrides = CustomModePaletteDto::emptyOverrides();
        foreach (CustomModePaletteDto::OVERRIDE_KEYS as $key) {
            $rawVal = $overrideData[$key] ?? null;
            if ($rawVal === null || $rawVal === '') {
                $normalizedOverrides[$key] = null;
                continue;
            }
            if (!is_string($rawVal)) {
                throw new ValidationException("Ungültiger Override-Wert im Import für {$modeLabel}.overrides.{$key}.");
            }
            $val = self::prependHashIfNeeded($rawVal);
            if (!self::isValidHexColor($val)) {
                throw new ValidationException("Ungültiger Hex-Farbwert im Import für {$modeLabel}.overrides.{$key}.");
            }
            $normalizedOverrides[$key] = $val;
        }

        return new CustomModePaletteDto(
            primary:         $normalizedCore['primary'],
            textOnPrimary:   $normalizedCore['text_on_primary'],
            bgBody:          $normalizedCore['bg_body'],
            bgSurface:       $normalizedCore['bg_surface'],
            textMain:        $normalizedCore['text_main'],
            bgSidebar:       $normalizedCore['bg_sidebar'],
            textSidebarMain: $normalizedCore['text_sidebar_main'],
            overrides:       $normalizedOverrides,
        );
    }

    /**
     * @return array{
     *   dark_sync_enabled: bool,
     *   dark_mood: DarkModeMood,
     *   light: CustomModePaletteDto,
     *   dark: CustomModePaletteDto
     * }|null
     */
    private static function decodePaletteArraySafe(string $rawJson, CustomModePaletteDto $fallbackLight): ?array
    {
        $decoded = @json_decode($rawJson, true, 16);
        if (!is_array($decoded)) {
            return null;
        }

        $darkMood = DarkModeMood::tryFrom((string) ($decoded['dark_mood'] ?? '')) ?? DarkModeMood::SLATE;
        $darkSync = array_key_exists('dark_sync_enabled', $decoded) ? (bool) $decoded['dark_sync_enabled'] : true;

        $light = self::hydrateModePaletteLenient(
            is_array($decoded['light'] ?? null) ? $decoded['light'] : [],
            $fallbackLight,
        );
        $fallbackDark = self::deriveDarkPaletteFromLight($light, $darkMood);
        $dark = self::hydrateModePaletteLenient(
            is_array($decoded['dark'] ?? null) ? $decoded['dark'] : [],
            $fallbackDark,
        );

        return [
            'dark_sync_enabled' => $darkSync,
            'dark_mood'         => $darkMood,
            'light'             => $light,
            'dark'              => $dark,
        ];
    }

    /**
     * @param array<string, mixed> $modeData
     */
    private static function hydrateModePaletteLenient(array $modeData, CustomModePaletteDto $fallback): CustomModePaletteDto
    {
        $coreData     = is_array($modeData['core'] ?? null) ? $modeData['core'] : [];
        $fallbackCore = $fallback->coreMap();
        $core         = [];
        foreach (CustomModePaletteDto::CORE_KEYS as $key) {
            $raw = is_string($coreData[$key] ?? null) ? $coreData[$key] : '';
            $core[$key] = self::normalizeHex($raw, $fallbackCore[$key]);
        }

        $overrideData = is_array($modeData['overrides'] ?? null) ? $modeData['overrides'] : [];
        $overrides    = CustomModePaletteDto::emptyOverrides();
        foreach (CustomModePaletteDto::OVERRIDE_KEYS as $key) {
            $raw = $overrideData[$key] ?? null;
            if (is_string($raw) && trim($raw) !== '') {
                $candidate = self::prependHashIfNeeded($raw);
                if (self::isValidHexColor($candidate)) {
                    $overrides[$key] = $candidate;
                }
            }
        }

        return new CustomModePaletteDto(
            primary:         $core['primary'],
            textOnPrimary:   $core['text_on_primary'],
            bgBody:          $core['bg_body'],
            bgSurface:       $core['bg_surface'],
            textMain:        $core['text_main'],
            bgSidebar:       $core['bg_sidebar'],
            textSidebarMain: $core['text_sidebar_main'],
            overrides:       $overrides,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function serializePalettePayload(
        CustomModePaletteDto $light,
        CustomModePaletteDto $dark,
        bool $darkSyncEnabled,
        DarkModeMood $darkMood,
    ): array {
        return [
            'version'           => self::PALETTE_SCHEMA_VERSION,
            'dark_sync_enabled' => $darkSyncEnabled,
            'dark_mood'         => $darkMood->value,
            'light'             => $light->toArray(),
            'dark'              => $dark->toArray(),
        ];
    }

    private function buildSettingsDto(
        ColorScheme $scheme,
        CustomModePaletteDto $lightPalette,
        CustomModePaletteDto $darkPalette,
        bool $darkSyncEnabled,
        DarkModeMood $darkMood,
    ): AppearanceSettingsDto {
        $computed = self::computePaletteTokens($lightPalette, $darkPalette);
        $lc       = $computed['light_contrast'];

        return new AppearanceSettingsDto(
            colorScheme:              $scheme,
            customPrimaryColor:       $lightPalette->primary,
            customSidebarColor:       $lightPalette->bgSidebar,
            primaryContrastRatio:     $lc['primary']['ratio'],
            sidebarContrastRatio:     $lc['sidebar']['ratio'],
            wcagPrimaryPassed:        $lc['primary']['passed'],
            wcagSidebarPassed:        $lc['sidebar']['passed'],
            computedTextOnPrimary:    $lightPalette->textOnPrimary,
            computedTextOnSidebar:    $lightPalette->textSidebarMain,
            customTextMainColor:      $lightPalette->textMain,
            customTextSidebarColor:   $lightPalette->textSidebarMain,
            customTextOnPrimaryColor: $lightPalette->textOnPrimary,
            textMainContrastRatio:    $lc['text_main']['ratio'],
            wcagTextMainPassed:       $lc['text_main']['passed'],
            darkSyncEnabled:          $darkSyncEnabled,
            darkMood:                 $darkMood,
            lightPalette:             $lightPalette,
            darkPalette:              $darkPalette,
            resolvedLightTokens:      $computed['light'],
            resolvedDarkTokens:       $computed['dark'],
            lightContrast:            $computed['light_contrast'],
            darkContrast:             $computed['dark_contrast'],
        );
    }

    /**
     * @param array<string, mixed> $cached
     * @return array{0: bool, 1: bool}
     */
    private function resolveSidebarLightnessFlags(ColorScheme $scheme, array $cached): array
    {
        if (!$scheme->isCustom()) {
            $preset = $scheme->studioPreset();
            return [
                self::calculateRelativeLuminance($preset['light']['bg_sidebar']) > 0.32,
                self::calculateRelativeLuminance($preset['dark']['bg_sidebar']) > 0.32,
            ];
        }

        $lightSidebar = self::DEFAULT_SIDEBAR_COLOR;
        $darkSidebar  = '#090d16';

        if (isset($cached['custom_palette']['light']['core']['bg_sidebar']) && is_string($cached['custom_palette']['light']['core']['bg_sidebar'])) {
            $lightSidebar = self::normalizeHex($cached['custom_palette']['light']['core']['bg_sidebar'], $lightSidebar);
        } elseif (isset($cached['custom_sidebar_color']) && is_string($cached['custom_sidebar_color'])) {
            $lightSidebar = self::normalizeHex($cached['custom_sidebar_color'], $lightSidebar);
        }

        if (isset($cached['custom_palette']['dark']['core']['bg_sidebar']) && is_string($cached['custom_palette']['dark']['core']['bg_sidebar'])) {
            $darkSidebar = self::normalizeHex($cached['custom_palette']['dark']['core']['bg_sidebar'], $darkSidebar);
        }

        return [
            self::calculateRelativeLuminance($lightSidebar) > 0.32,
            self::calculateRelativeLuminance($darkSidebar) > 0.32,
        ];
    }

    private function resolveCustomCssVersion(): string
    {
        if (is_file($this->customCssFilePath)) {
            $mtime = @filemtime($this->customCssFilePath);
            if ($mtime !== false) {
                return (string) $mtime;
            }
        }

        if (is_file($this->cacheFilePath)) {
            $mtime = @filemtime($this->cacheFilePath);
            if ($mtime !== false) {
                return (string) $mtime;
            }
        }

        return '1';
    }

    private function writeRuntimeArtifacts(
        ColorScheme $scheme,
        CustomModePaletteDto $lightPalette,
        CustomModePaletteDto $darkPalette,
        bool $darkSyncEnabled,
        DarkModeMood $darkMood,
        string $updatedAt,
    ): void {
        // Bestehenden Branding-Block in storage/appearance.json bewahren (F-116)
        $existingBranding = null;
        if (is_file($this->cacheFilePath)) {
            $existing = @json_decode((string) file_get_contents($this->cacheFilePath), true);
            if (is_array($existing) && isset($existing['branding']) && is_array($existing['branding'])) {
                $existingBranding = $existing['branding'];
            }
        }

        $cacheData = [
            'color_scheme'                 => $scheme->value,
            'custom_primary_color'         => $lightPalette->primary,
            'custom_sidebar_color'         => $lightPalette->bgSidebar,
            'custom_text_main_color'       => $lightPalette->textMain,
            'custom_text_sidebar_color'    => $lightPalette->textSidebarMain,
            'custom_text_on_primary_color' => $lightPalette->textOnPrimary,
            'custom_palette'               => self::serializePalettePayload($lightPalette, $darkPalette, $darkSyncEnabled, $darkMood),
            'updated_at'                   => $updatedAt,
        ];
        if ($existingBranding !== null) {
            $cacheData['branding'] = $existingBranding;
        }

        $jsonPayload = json_encode($cacheData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($jsonPayload)) {
            $this->writeFileAtomically($this->cacheFilePath, $jsonPayload);
        }

        $cssPayload = self::generateCustomSchemeCssFromPalettes($lightPalette, $darkPalette);
        $this->writeFileAtomically($this->customCssFilePath, $cssPayload);
    }

    /**
     * Atomares, nicht-blockierendes Schreiben von Laufzeit-Artefakten (verhindert Teil-Reads
     * bei parallelen Requests und bricht bei schreibgeschütztem Dateisystem nicht ab).
     */
    private function writeFileAtomically(string $path, string $content): void
    {
        try {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            if (!is_dir($dir)) {
                return;
            }

            $tmpPath = $path . '.tmp.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmpPath, $content) !== false) {
                @chmod($tmpPath, 0640);
                if (!@rename($tmpPath, $path)) {
                    @unlink($tmpPath);
                    @file_put_contents($path, $content);
                    @chmod($path, 0640);
                }
                return;
            }

            @file_put_contents($path, $content);
            @chmod($path, 0640);
        } catch (Throwable) {
            // Nicht-blockierend bei schreibgeschütztem Dateisystem
        }
    }

    private static function pickOverride(CustomModePaletteDto $palette, string $key, string $autoFallback): string
    {
        $raw = $palette->override($key);
        if ($raw === null) {
            return $autoFallback;
        }
        $normalized = self::prependHashIfNeeded($raw);
        return self::isValidHexColor($normalized) ? $normalized : $autoFallback;
    }

    private static function prependHashIfNeeded(string $hex): string
    {
        $trimmed = strtolower(trim($hex));
        if ($trimmed !== '' && !str_starts_with($trimmed, '#')) {
            return '#' . $trimmed;
        }
        return $trimmed;
    }

    private static function normalizeHex(string $hex, string $fallback): string
    {
        $trimmed = self::prependHashIfNeeded($hex);
        return self::isValidHexColor($trimmed) ? $trimmed : $fallback;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function hexToRgb(string $hex): array
    {
        $clean = ltrim(self::normalizeHex($hex, '#000000'), '#');
        return [
            (int) hexdec(substr($clean, 0, 2)),
            (int) hexdec(substr($clean, 2, 2)),
            (int) hexdec(substr($clean, 4, 2)),
        ];
    }

    private static function rgbToHex(int $r, int $g, int $b): string
    {
        $r = max(0, min(255, $r));
        $g = max(0, min(255, $g));
        $b = max(0, min(255, $b));
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }

    /**
     * Mischt zwei Hex-Farben ($weight = 0.0 -> 100% $hex1, $weight = 1.0 -> 100% $hex2).
     */
    private static function mixColors(string $hex1, string $hex2, float $weight): string
    {
        $w = max(0.0, min(1.0, $weight));
        [$r1, $g1, $b1] = self::hexToRgb($hex1);
        [$r2, $g2, $b2] = self::hexToRgb($hex2);

        return self::rgbToHex(
            (int) round($r1 * (1.0 - $w) + $r2 * $w),
            (int) round($g1 * (1.0 - $w) + $g2 * $w),
            (int) round($b1 * (1.0 - $w) + $b2 * $w),
        );
    }

    /**
     * Passt die Helligkeit einer Hex-Farbe prozentual an (-100 bis +100).
     */
    private static function adjustBrightness(string $hex, int $percent): string
    {
        if ($percent >= 0) {
            return self::mixColors($hex, '#ffffff', $percent / 100.0);
        }
        return self::mixColors($hex, '#000000', abs($percent) / 100.0);
    }
}
