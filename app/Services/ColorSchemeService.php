<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\AppearanceSettingsDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveAppearanceSettingsDto;
use App\Enums\ColorScheme;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Verwaltet das globale Corporate-Design, Farbschema & die Schriftfarben der ServiceAnker-Instanz (F-062).
 *
 * - Persistiert Einstellungen revisionssicher in `system_settings` und `audit_logs`.
 * - Berechnet automatisch alle abgeleiteten Hell- und Dunkel-Modus-Farbvariablen (inkl. Sekundär-/Muted-Schriftfarben
 *   und intelligenter Dark-Mode-Adaption mit Farbton-Erhalt) sowie die 3-fachen WCAG-2.1-Kontrastwerte.
 * - Synchronisiert `storage/appearance.json` und `storage/appearance/custom-scheme.css`
 *   (im beschreibbaren Laufzeit-Speicher außerhalb des schreibgeschützten `public/`-Codes)
 *   für flackerfreies Server-Rendering (Zero-FOUC) ohne Inline-Styles in Views.
 */
final class ColorSchemeService
{
    public const CACHE_RELATIVE_PATH      = 'storage/appearance.json';
    public const CUSTOM_CSS_RELATIVE_PATH = 'storage/appearance/custom-scheme.css';
    public const CUSTOM_CSS_URL           = '/appearance/custom-scheme.css';

    public const DEFAULT_PRIMARY_COLOR         = '#2563eb';
    public const DEFAULT_SIDEBAR_COLOR         = '#0f172a';
    public const DEFAULT_TEXT_MAIN_COLOR       = '#0f172a';
    public const DEFAULT_TEXT_SIDEBAR_COLOR    = '#f8fafc';
    public const DEFAULT_TEXT_ON_PRIMARY_COLOR = '#ffffff';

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
     * Lädt die aktuellen Farbschema- und Schriftfarben-Einstellungen inklusive berechneter WCAG-2.1-Kontrastwerte.
     */
    public function getSettings(): AppearanceSettingsDto
    {
        $schemeValue     = ColorScheme::BLUE->value;
        $primaryHex      = self::DEFAULT_PRIMARY_COLOR;
        $sidebarHex      = self::DEFAULT_SIDEBAR_COLOR;
        $textMainHex     = self::DEFAULT_TEXT_MAIN_COLOR;
        $textSidebarHex  = self::DEFAULT_TEXT_SIDEBAR_COLOR;
        $textOnPrimary   = self::DEFAULT_TEXT_ON_PRIMARY_COLOR;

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
                        'appearance.custom_text_on_primary_color'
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
            }
        }

        $scheme = ColorScheme::tryFrom($schemeValue) ?? ColorScheme::BLUE;
        return $this->buildSettingsDto($scheme, $primaryHex, $sidebarHex, $textMainHex, $textSidebarHex, $textOnPrimary);
    }

    /**
     * Speichert das globale Farbschema inkl. Schriftfarben atomar in `system_settings`,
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

        $primaryHex = self::prependHashIfNeeded($dto->customPrimaryColor);
        if (!self::isValidHexColor($primaryHex)) {
            $errors['custom_primary_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Primärfarbe an (z. B. #2563eb).';
        }

        $sidebarHex = self::prependHashIfNeeded($dto->customSidebarColor);
        if (!self::isValidHexColor($sidebarHex)) {
            $errors['custom_sidebar_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Sidebar-Farbe an (z. B. #0f172a).';
        }

        $textMainHex = self::prependHashIfNeeded($dto->customTextMainColor);
        if (!self::isValidHexColor($textMainHex)) {
            $errors['custom_text_main_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Haupttextfarbe an (z. B. #0f172a).';
        }

        $textSidebarHex = self::prependHashIfNeeded($dto->customTextSidebarColor);
        if (!self::isValidHexColor($textSidebarHex)) {
            $errors['custom_text_sidebar_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Sidebar-Schriftfarbe an (z. B. #f8fafc).';
        }

        $textOnPrimaryHex = self::prependHashIfNeeded($dto->customTextOnPrimaryColor);
        if (!self::isValidHexColor($textOnPrimaryHex)) {
            $errors['custom_text_on_primary_color'] = 'Bitte gib einen gültigen 6-stelligen Hex-Farbwert für die Button-Schriftfarbe an (z. B. #ffffff).';
        }

        if ($errors !== []) {
            throw new ValidationException('Ungültige Farbwerte in der Erscheinungsbild-Konfiguration.', $errors);
        }

        $oldDto = $this->getSettings();
        $nowStr = $this->clock->now()->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $pairs = [
            'appearance.color_scheme'                 => $dto->colorScheme->value,
            'appearance.custom_primary_color'         => $primaryHex,
            'appearance.custom_sidebar_color'         => $sidebarHex,
            'appearance.custom_text_main_color'       => $textMainHex,
            'appearance.custom_text_sidebar_color'    => $textSidebarHex,
            'appearance.custom_text_on_primary_color' => $textOnPrimaryHex,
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
                        ],
                        newValues:   [
                            'color_scheme'                 => $dto->colorScheme->value,
                            'custom_primary_color'         => $primaryHex,
                            'custom_sidebar_color'         => $sidebarHex,
                            'custom_text_main_color'       => $textMainHex,
                            'custom_text_sidebar_color'    => $textSidebarHex,
                            'custom_text_on_primary_color' => $textOnPrimaryHex,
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

        $this->writeRuntimeArtifacts($dto->colorScheme, $primaryHex, $sidebarHex, $textMainHex, $textSidebarHex, $textOnPrimaryHex, $nowStr);

        return $this->buildSettingsDto($dto->colorScheme, $primaryHex, $sidebarHex, $textMainHex, $textSidebarHex, $textOnPrimaryHex);
    }

    /**
     * Schneller Layout-Resolver für `App\Core\View` (nutzt `storage/appearance.json` mit DB-Fallback).
     *
     * @return array{colorScheme: string, customCssVersion: string}
     */
    public function resolveLayoutData(): array
    {
        if (is_file($this->cacheFilePath)) {
            $cached = @json_decode((string) file_get_contents($this->cacheFilePath), true);
            if (is_array($cached) && isset($cached['color_scheme']) && is_string($cached['color_scheme'])) {
                $scheme = ColorScheme::tryFrom($cached['color_scheme']) ?? ColorScheme::BLUE;
                return [
                    'colorScheme'      => $scheme->value,
                    'customCssVersion' => $this->resolveCustomCssVersion(),
                ];
            }
        }

        $dto = $this->getSettings();

        return [
            'colorScheme'      => $dto->colorScheme->value,
            'customCssVersion' => $this->resolveCustomCssVersion(),
        ];
    }

    /**
     * Liefert das generierte Corporate-Design-Stylesheet aus `storage/appearance/custom-scheme.css`.
     * Existiert die Datei noch nicht (z. B. frisches Volume oder nach Demo-Reset), wird sie aus
     * den aktiven Einstellungen bzw. Standardfarben generiert und nicht-blockierend gecacht.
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
        $css = self::generateCustomSchemeCss(
            $dto->customPrimaryColor,
            $dto->customSidebarColor,
            $dto->customTextMainColor,
            $dto->customTextSidebarColor,
            $dto->customTextOnPrimaryColor,
        );

        $this->writeFileAtomically($this->customCssFilePath, $css);

        return $css;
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

    // =========================================================================
    // 2. WCAG-2.1-KONTRAST & DESIGN-TOKEN-BERECHNUNG
    // =========================================================================

    /**
     * Empfiehlt optimale WCAG-konforme Schriftfarben passend zu den gewählten Primär- und Sidebar-Hintergrundfarben.
     *
     * @return array{text_main: string, text_sidebar: string, text_on_primary: string}
     */
    public static function suggestOptimalTextColors(string $primaryHex, string $sidebarHex): array
    {
        $primaryHex = self::normalizeHex($primaryHex, self::DEFAULT_PRIMARY_COLOR);
        $sidebarHex = self::normalizeHex($sidebarHex, self::DEFAULT_SIDEBAR_COLOR);

        // 1. Haupttextfarbe mit dezenter Tönung aus der Sidebar-/Primärfarbe, aber hohem Kontrast auf Weiß (>= 14:1)
        $textMain = self::mixColors('#0f172a', $sidebarHex, 0.35);
        if (self::calculateContrastRatio($textMain, '#ffffff') < 10.0) {
            $textMain = '#0f172a';
        }

        // 2. Sidebar-Schriftfarbe je nach Luminanz der Sidebar
        $sidebarLum = self::calculateRelativeLuminance($sidebarHex);
        $textSidebar = ($sidebarLum > 0.32) ? '#0f172a' : '#f8fafc';

        // 3. Button-Schriftfarbe auf Primärfarbe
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
     * Berechnet aus Primär-, Sidebar- und den 3 Schriftfarben sämtliche CSS Custom Properties für Hell- und Dunkel-Modus.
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

        // Kontrastberechnung für alle 3 Schriftbereiche im hellen Referenzmodus
        $textMainRatio = self::calculateContrastRatio($textMain, '#ffffff');
        $sidebarRatio  = self::calculateContrastRatio($sidebarHex, $textSidebarMain);
        $primaryRatio  = self::calculateContrastRatio($primaryHex, $textOnPrimary);

        // Abgeleitete Fließtext-Nuancen im hellen Modus (--text-secondary & --text-muted)
        $textSecondary = self::mixColors($textMain, '#ffffff', 0.22);
        $textMuted     = self::mixColors($textMain, '#ffffff', 0.45);

        // Primär-Nuancen im hellen Modus
        $primaryHover      = self::adjustBrightness($primaryHex, -14);
        $primaryLight      = self::mixColors('#ffffff', $primaryHex, 0.16);
        $primarySubtle     = self::mixColors('#ffffff', $primaryHex, 0.08);
        $primaryBorder     = self::mixColors('#ffffff', $primaryHex, 0.30);
        $primaryTextStrong = self::adjustBrightness($primaryHex, -26);

        // Primär-Nuancen im dunklen Modus (aufgehellt für optimalen Kontrast auf #1e293b)
        $darkPrimary       = self::mixColors($primaryHex, '#ffffff', 0.20);
        [$dpr, $dpg, $dpb] = self::hexToRgb($darkPrimary);
        $darkPrimaryHover  = $primaryHex;
        $darkPrimaryStrong = self::mixColors($primaryHex, '#ffffff', 0.58);
        $darkTextOnPrimary = self::calculateContrastRatio($darkPrimary, $textOnPrimary) >= 3.0
            ? $textOnPrimary
            : (self::calculateContrastRatio($darkPrimary, '#ffffff') >= 3.0 ? '#ffffff' : '#0f172a');

        // Intelligente Dark-Mode-Adaption für Haupttext (behält den Farbton-Tint bei und sichert >= 4.5:1 auf #1e293b)
        $darkTextMain = (self::calculateContrastRatio($textMain, '#1e293b') >= 7.0)
            ? $textMain
            : self::mixColors('#f1f5f9', $textMain, 0.12);
        $darkTextSecondary = self::mixColors('#cbd5e1', $textMain, 0.12);
        $darkTextMuted     = self::mixColors('#94a3b8', $textMain, 0.10);

        // Sidebar-Nuancen im hellen Modus
        $sidebarLum       = self::calculateRelativeLuminance($sidebarHex);
        $sidebarIsLight   = $sidebarLum > 0.32;
        $textSidebarMuted = self::mixColors($sidebarHex, $textSidebarMain, 0.65);
        $sidebarElevated  = $sidebarIsLight
            ? self::adjustBrightness($sidebarHex, -7)
            : self::adjustBrightness($sidebarHex, 10);
        $borderSidebar    = $sidebarIsLight
            ? self::adjustBrightness($sidebarHex, -14)
            : self::adjustBrightness($sidebarHex, 18);

        // Sidebar im dunklen Modus
        $darkSidebar         = $sidebarIsLight
            ? self::mixColors('#090d16', $sidebarHex, 0.25)
            : self::adjustBrightness($sidebarHex, -6);
        $darkSidebarElevated = self::adjustBrightness($darkSidebar, 8);
        $darkBorderSidebar   = self::adjustBrightness($darkSidebar, 15);
        $darkTextSidebarMain = self::calculateContrastRatio($darkSidebar, $textSidebarMain) >= 4.5
            ? $textSidebarMain
            : self::mixColors('#f8fafc', $textSidebarMain, 0.20);
        $darkTextSidebarMuted = self::mixColors($darkSidebar, $darkTextSidebarMain, 0.64);

        return [
            'light' => [
                '--primary'             => $primaryHex,
                '--primary-hover'       => $primaryHover,
                '--primary-light'       => $primaryLight,
                '--primary-subtle'      => $primarySubtle,
                '--primary-border'      => $primaryBorder,
                '--primary-text-strong' => $primaryTextStrong,
                '--text-on-primary'     => $textOnPrimary,
                '--text-main'           => $textMain,
                '--text-secondary'      => $textSecondary,
                '--text-muted'          => $textMuted,
                '--bg-sidebar'          => $sidebarHex,
                '--bg-sidebar-elevated' => $sidebarElevated,
                '--border-sidebar'      => $borderSidebar,
                '--text-sidebar-main'   => $textSidebarMain,
                '--text-sidebar-muted'  => $textSidebarMuted,
            ],
            'dark' => [
                '--primary'             => $darkPrimary,
                '--primary-hover'       => $darkPrimaryHover,
                '--primary-light'       => sprintf('rgba(%d, %d, %d, 0.18)', $dpr, $dpg, $dpb),
                '--primary-subtle'      => sprintf('rgba(%d, %d, %d, 0.12)', $dpr, $dpg, $dpb),
                '--primary-border'      => sprintf('rgba(%d, %d, %d, 0.35)', $dpr, $dpg, $dpb),
                '--primary-text-strong' => $darkPrimaryStrong,
                '--text-on-primary'     => $darkTextOnPrimary,
                '--text-main'           => $darkTextMain,
                '--text-secondary'      => $darkTextSecondary,
                '--text-muted'          => $darkTextMuted,
                '--bg-sidebar'          => $darkSidebar,
                '--bg-sidebar-elevated' => $darkSidebarElevated,
                '--border-sidebar'      => $darkBorderSidebar,
                '--text-sidebar-main'   => $darkTextSidebarMain,
                '--text-sidebar-muted'  => $darkTextSidebarMuted,
            ],
            'contrast' => [
                'primary_ratio'         => round($primaryRatio, 2),
                'sidebar_ratio'         => round($sidebarRatio, 2),
                'text_main_ratio'       => round($textMainRatio, 2),
                'wcag_primary_passed'   => $primaryRatio >= 3.0,
                'wcag_sidebar_passed'   => $sidebarRatio >= 4.5,
                'wcag_text_main_passed' => $textMainRatio >= 4.5,
                'text_on_primary'       => $textOnPrimary,
                'text_on_sidebar'       => $textSidebarMain,
                'text_main'             => $textMain,
            ],
        ];
    }

    /**
     * Erzeugt den vollständigen CSS-Inhalt für `storage/appearance/custom-scheme.css`.
     */
    public static function generateCustomSchemeCss(
        string $primaryHex,
        string $sidebarHex,
        ?string $textMainHex = null,
        ?string $textSidebarHex = null,
        ?string $textOnPrimaryHex = null,
    ): string {
        $tokens = self::computeDerivedTokens($primaryHex, $sidebarHex, $textMainHex, $textSidebarHex, $textOnPrimaryHex);

        $lightLines = [];
        foreach ($tokens['light'] as $prop => $val) {
            $lightLines[] = "    {$prop}: {$val};";
        }
        $lightBlock = implode("\n", $lightLines);

        $darkLines = [];
        foreach ($tokens['dark'] as $prop => $val) {
            $darkLines[] = "    {$prop}: {$val};";
        }
        $darkBlock = implode("\n", $darkLines);

        $darkMediaLines = [];
        foreach ($tokens['dark'] as $prop => $val) {
            $darkMediaLines[] = "        {$prop}: {$val};";
        }
        $darkMediaBlock = implode("\n", $darkMediaLines);

        return <<<CSS
/**
 * Automatisch generiertes Corporate-Design-Stylesheet (F-062).
 * Wird durch App\\Services\\ColorSchemeService beim Speichern in den Systemeinstellungen aktualisiert.
 */
:root {
    --swatch-custom-primary: {$tokens['light']['--primary']};
    --swatch-custom-sidebar: {$tokens['light']['--bg-sidebar']};
    --swatch-custom-text: {$tokens['light']['--text-main']};
    --swatch-custom-sidebar-text: {$tokens['light']['--text-sidebar-main']};
    --swatch-custom-on-primary: {$tokens['light']['--text-on-primary']};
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
    // 3. INTERNE FARBMATHEMATIK & LAUFZEIT-ARTEFAKTE
    // =========================================================================

    private function buildSettingsDto(
        ColorScheme $scheme,
        string $primaryHex,
        string $sidebarHex,
        string $textMainHex,
        string $textSidebarHex,
        string $textOnPrimaryHex,
    ): AppearanceSettingsDto {
        $tokens   = self::computeDerivedTokens($primaryHex, $sidebarHex, $textMainHex, $textSidebarHex, $textOnPrimaryHex);
        $contrast = $tokens['contrast'];

        return new AppearanceSettingsDto(
            colorScheme:              $scheme,
            customPrimaryColor:       $primaryHex,
            customSidebarColor:       $sidebarHex,
            primaryContrastRatio:     $contrast['primary_ratio'],
            sidebarContrastRatio:     $contrast['sidebar_ratio'],
            wcagPrimaryPassed:        $contrast['wcag_primary_passed'],
            wcagSidebarPassed:        $contrast['wcag_sidebar_passed'],
            computedTextOnPrimary:    $contrast['text_on_primary'],
            computedTextOnSidebar:    $contrast['text_on_sidebar'],
            customTextMainColor:      $contrast['text_main'],
            customTextSidebarColor:   $contrast['text_on_sidebar'],
            customTextOnPrimaryColor: $contrast['text_on_primary'],
            textMainContrastRatio:    $contrast['text_main_ratio'],
            wcagTextMainPassed:       $contrast['wcag_text_main_passed'],
        );
    }

    private function writeRuntimeArtifacts(
        ColorScheme $scheme,
        string $primaryHex,
        string $sidebarHex,
        string $textMainHex,
        string $textSidebarHex,
        string $textOnPrimaryHex,
        string $updatedAt,
    ): void {
        $jsonPayload = json_encode([
            'color_scheme'                 => $scheme->value,
            'custom_primary_color'         => $primaryHex,
            'custom_sidebar_color'         => $sidebarHex,
            'custom_text_main_color'       => $textMainHex,
            'custom_text_sidebar_color'    => $textSidebarHex,
            'custom_text_on_primary_color' => $textOnPrimaryHex,
            'updated_at'                   => $updatedAt,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (is_string($jsonPayload)) {
            $this->writeFileAtomically($this->cacheFilePath, $jsonPayload);
        }

        $cssPayload = self::generateCustomSchemeCss(
            $primaryHex,
            $sidebarHex,
            $textMainHex,
            $textSidebarHex,
            $textOnPrimaryHex,
        );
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
                @mkdir($dir, 0775, true);
            }
            if (!is_dir($dir)) {
                return;
            }

            $tmpPath = $path . '.tmp.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmpPath, $content) !== false) {
                if (!@rename($tmpPath, $path)) {
                    @unlink($tmpPath);
                    @file_put_contents($path, $content);
                }
                return;
            }

            @file_put_contents($path, $content);
        } catch (Throwable) {
            // Nicht-blockierend bei schreibgeschütztem Dateisystem
        }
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
