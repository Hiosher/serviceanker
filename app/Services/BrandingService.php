<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\DemoMode;
use App\Core\SvgSanitizer;
use App\Core\SystemClock;
use App\DTOs\BrandingSettingsDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBrandingSettingsDto;
use App\DTOs\UploadedFileDto;
use App\Enums\BrandLogoDisplayMode;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use DateTimeZone;
use finfo;
use PDO;
use Throwable;

/**
 * Verwaltet Markenidentität & White-Labeling (App-Titel, Login-Untertitel, Logo Hell/Dunkel,
 * Favicon, Logo-Darstellungsmodus & dauerhaften Footer-Hinweis „Powered by ServiceAnker“) unabhängig vom Farbschema (F-116).
 *
 * Sicherheits- & Architektur-Invarianten:
 * - Uploads werden vor dem Schreiben gegen Größenlimit, Extension-Allowlist, Magic-Bytes (`finfo`),
 *   Bild-Integrität (`getimagesize` / ICO-Header) bzw. `SvgSanitizer` geprüft.
 * - Dateiendungen werden strikt aus dem verifizierten MIME-Typ abgeleitet; Ablage ausschließlich
 *   außerhalb von `public/` unter `storage/appearance/branding/` (`0750`/`0640`).
 * - Auslieferung prüft Pfad-Containment via `realpath()`.
 * - Jede Änderung wird atomar in `system_settings` (`appearance.brand_*`) und `audit_logs` protokolliert
 *   sowie im gemeinsamen Laufzeit-Cache `storage/appearance.json` (unter Erhalt des Farbschemas) gespiegelt.
 * - Der Footer-Hinweis „Powered by ServiceAnker“ bleibt bei eigenem Portalnamen stets aktiv (`showPoweredBy = true`)
 *   und lässt sich weder über UI, POST-Parameter noch über Altdaten/Cache deaktivieren.
 * - Im öffentlichen Demo-Modus (`APP_DEMO_MODE=true`, F-073) sind Schreibänderungen fail-closed gesperrt,
 *   um Defacing über Portalname, Tagline, Logos oder Favicon zu verhindern.
 */
final class BrandingService
{
    public const DEFAULT_APP_NAME       = 'ServiceAnker';
    public const DEFAULT_FAVICON_URL    = '/assets/favicon.svg';
    public const BRANDING_RELATIVE_DIR  = 'storage/appearance/branding';

    public const URL_LOGO_LIGHT = '/appearance/brand-logo-light';
    public const URL_LOGO_DARK  = '/appearance/brand-logo-dark';
    public const URL_FAVICON    = '/appearance/favicon';

    public const MAX_APP_NAME_LENGTH = 60;
    public const MAX_TAGLINE_LENGTH  = 140;
    public const MAX_LOGO_BYTES      = 524_288; // 512 KB
    public const MAX_FAVICON_BYTES   = 262_144; // 256 KB

    private const SLOT_LOGO_LIGHT = 'logo_light';
    private const SLOT_LOGO_DARK  = 'logo_dark';
    private const SLOT_FAVICON    = 'favicon';

    /** @var array<string, string> */
    private const MIME_TO_EXT = [
        'image/png'                => 'png',
        'image/webp'               => 'webp',
        'image/svg+xml'            => 'svg',
        'image/x-icon'             => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];

    /** @var array<string, string> */
    private const EXT_TO_MIME = [
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'svg'  => 'image/svg+xml',
        'ico'  => 'image/x-icon',
    ];

    private ClockInterface $clock;
    private ?PDO $pdo = null;
    private ?AuditLogRepository $auditLogRepository = null;
    private DateTimeZone $utc;
    private string $cacheFilePath;
    private string $brandingDirPath;

    public function __construct(
        ?PDO $pdo = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ClockInterface $clock = null,
        ?string $cacheFilePath = null,
        ?string $brandingDirPath = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
        $this->utc   = new DateTimeZone('UTC');

        $rootDir = dirname(__DIR__, 2);
        $this->cacheFilePath   = $cacheFilePath ?? ($rootDir . '/' . ColorSchemeService::CACHE_RELATIVE_PATH);
        $this->brandingDirPath = $brandingDirPath ?? ($rootDir . '/' . self::BRANDING_RELATIVE_DIR);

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
    // 1. LADEN, SPEICHERN & SCHNELLZUGRIFFE
    // =========================================================================

    public function getSettings(): BrandingSettingsDto
    {
        $appName       = self::DEFAULT_APP_NAME;
        $tagline       = '';
        $displayRaw    = BrandLogoDisplayMode::LOGO_AND_TITLE->value;
        $showPoweredBy = true;
        $logoLightFile = '';
        $logoDarkFile  = '';
        $faviconFile   = '';

        $loadedFromDb = false;

        if ($this->pdo !== null) {
            try {
                $stmt = $this->pdo->query(
                    "SELECT `setting_key`, `setting_value` FROM `system_settings` WHERE `setting_key` IN (
                        'appearance.brand_name',
                        'appearance.brand_tagline',
                        'appearance.brand_logo_display',
                        'appearance.brand_show_powered_by',
                        'appearance.brand_logo_light_file',
                        'appearance.brand_logo_dark_file',
                        'appearance.brand_favicon_file'
                    )"
                );
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $loadedFromDb = true;
                        $key = (string) ($row['setting_key'] ?? '');
                        $val = trim((string) ($row['setting_value'] ?? ''));
                        if ($key === 'appearance.brand_name' && $val !== '') {
                            $appName = $val;
                        } elseif ($key === 'appearance.brand_tagline') {
                            $tagline = $val;
                        } elseif ($key === 'appearance.brand_logo_display' && $val !== '') {
                            $displayRaw = $val;
                        } elseif ($key === 'appearance.brand_show_powered_by') {
                            // „Powered by ServiceAnker“ ist dauerhaft aktiv (auch bei Altwerten '0')
                            $showPoweredBy = true;
                        } elseif ($key === 'appearance.brand_logo_light_file') {
                            $logoLightFile = self::sanitizeStoredFilename($val);
                        } elseif ($key === 'appearance.brand_logo_dark_file') {
                            $logoDarkFile = self::sanitizeStoredFilename($val);
                        } elseif ($key === 'appearance.brand_favicon_file') {
                            $faviconFile = self::sanitizeStoredFilename($val);
                        }
                    }
                }
            } catch (Throwable) {
                // Fallback auf Laufzeit-Cache oder Standardwerte
            }
        }

        if (!$loadedFromDb && is_file($this->cacheFilePath)) {
            $cached = @json_decode((string) file_get_contents($this->cacheFilePath), true);
            $b = is_array($cached['branding'] ?? null) ? $cached['branding'] : null;
            if (is_array($b)) {
                if (is_string($b['app_name'] ?? null) && trim($b['app_name']) !== '') {
                    $appName = trim($b['app_name']);
                }
                if (is_string($b['login_tagline'] ?? null)) {
                    $tagline = trim($b['login_tagline']);
                }
                if (is_string($b['logo_display'] ?? null) && $b['logo_display'] !== '') {
                    $displayRaw = $b['logo_display'];
                }
                $showPoweredBy = true;
                if (is_string($b['logo_light_file'] ?? null)) {
                    $logoLightFile = self::sanitizeStoredFilename($b['logo_light_file']);
                }
                if (is_string($b['logo_dark_file'] ?? null)) {
                    $logoDarkFile = self::sanitizeStoredFilename($b['logo_dark_file']);
                }
                if (is_string($b['favicon_file'] ?? null)) {
                    $faviconFile = self::sanitizeStoredFilename($b['favicon_file']);
                }
            }
        }

        $displayMode = BrandLogoDisplayMode::tryFrom($displayRaw) ?? BrandLogoDisplayMode::LOGO_AND_TITLE;

        return $this->buildDto($appName, $tagline, $displayMode, $showPoweredBy, $logoLightFile, $logoDarkFile, $faviconFile);
    }

    /**
     * Schneller Cache-first-Zugriff auf den konfigurierten Portalnamen (Layouts, E-Mails, PDFs, TOTP).
     */
    public function getAppName(): string
    {
        if (is_file($this->cacheFilePath)) {
            $cached = @json_decode((string) file_get_contents($this->cacheFilePath), true);
            $name = $cached['branding']['app_name'] ?? null;
            if (is_string($name) && trim($name) !== '') {
                return trim($name);
            }
        }

        return $this->getSettings()->appName;
    }

    /**
     * Statischer Schnellzugriff für Stellen ohne injizierten `BrandingService` (z. B. `Response::abort`, PDFs, TOTP).
     * Liest direkt `storage/appearance.json` (zero DB queries auf dem Hot-Path) mit sauberem Fallback.
     */
    public static function resolveCurrentAppName(?string $cacheFilePath = null): string
    {
        $path = $cacheFilePath ?? (dirname(__DIR__, 2) . '/' . ColorSchemeService::CACHE_RELATIVE_PATH);
        if (is_file($path)) {
            $cached = @json_decode((string) @file_get_contents($path), true);
            $name = $cached['branding']['app_name'] ?? null;
            if (is_string($name) && trim($name) !== '') {
                return trim($name);
            }
        }

        return self::DEFAULT_APP_NAME;
    }

    /**
     * Bereitet alle Branding-Variablen für `App\Core\View` cache-first auf (keine DB-Abfrage im Hot-Path).
     *
     * @return array{
     *   brandAppName: string,
     *   brandTagline: string,
     *   brandLogoDisplay: string,
     *   brandShowPoweredBy: bool,
     *   brandHasCustomAppName: bool,
     *   brandLogoLightUrl: string,
     *   brandLogoDarkUrl: string,
     *   brandFaviconUrl: string,
     *   brandHasCustomLogoLight: bool,
     *   brandHasCustomLogoDark: bool,
     *   brandHasCustomFavicon: bool
     * }
     */
    public function resolveLayoutData(): array
    {
        $dto = null;

        if (is_file($this->cacheFilePath)) {
            $cached = @json_decode((string) file_get_contents($this->cacheFilePath), true);
            if (is_array($cached) && isset($cached['branding']) && is_array($cached['branding'])) {
                $b = $cached['branding'];
                $appName       = is_string($b['app_name'] ?? null) && trim($b['app_name']) !== '' ? trim($b['app_name']) : self::DEFAULT_APP_NAME;
                $tagline       = is_string($b['login_tagline'] ?? null) ? trim($b['login_tagline']) : '';
                $displayMode   = BrandLogoDisplayMode::tryFrom((string) ($b['logo_display'] ?? '')) ?? BrandLogoDisplayMode::LOGO_AND_TITLE;
                $showPoweredBy = true;
                $logoLightFile = self::sanitizeStoredFilename((string) ($b['logo_light_file'] ?? ''));
                $logoDarkFile  = self::sanitizeStoredFilename((string) ($b['logo_dark_file'] ?? ''));
                $faviconFile   = self::sanitizeStoredFilename((string) ($b['favicon_file'] ?? ''));
                $dto = $this->buildDto($appName, $tagline, $displayMode, $showPoweredBy, $logoLightFile, $logoDarkFile, $faviconFile);
            }
        }

        if ($dto === null) {
            $dto = $this->getSettings();
        }

        return [
            'brandAppName'            => $dto->appName,
            'brandTagline'            => $dto->loginTagline,
            'brandLogoDisplay'        => $dto->logoDisplayMode->value,
            'brandShowPoweredBy'      => $dto->showPoweredBy,
            'brandHasCustomAppName'   => $dto->hasCustomAppName,
            'brandLogoLightUrl'       => $dto->logoLightUrl,
            'brandLogoDarkUrl'        => $dto->logoDarkUrl,
            'brandFaviconUrl'         => $dto->faviconUrl,
            'brandHasCustomLogoLight' => $dto->hasCustomLogoLight,
            'brandHasCustomLogoDark'  => $dto->hasCustomLogoDark,
            'brandHasCustomFavicon'   => $dto->hasCustomFavicon,
        ];
    }

    /**
     * Speichert Markenidentität & White-Labeling-Uploads atomar in `system_settings`,
     * schreibt einen Audit-Log-Eintrag und aktualisiert den Laufzeit-Cache.
     *
     * @throws ValidationException
     */
    public function saveSettings(
        SaveBrandingSettingsDto $dto,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null,
    ): BrandingSettingsDto {
        // Defacing-Schutz im öffentlichen Demo-Modus (F-073 / F-116): keine Mutationen an Name, Logos oder Favicon
        DemoMode::assertNotDemoMode('Markenidentität & White-Labeling ändern');

        $errors = [];

        $appName = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $dto->appName));
        if ($appName === '') {
            $appName = self::DEFAULT_APP_NAME;
        }
        if (self::utf8Length($appName) > self::MAX_APP_NAME_LENGTH) {
            $errors['brand_name'] = 'Der Portalname darf maximal ' . self::MAX_APP_NAME_LENGTH . ' Zeichen lang sein.';
        }

        $tagline = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $dto->loginTagline));
        if (self::utf8Length($tagline) > self::MAX_TAGLINE_LENGTH) {
            $errors['brand_tagline'] = 'Der Login-Untertitel darf maximal ' . self::MAX_TAGLINE_LENGTH . ' Zeichen lang sein.';
        }

        $oldDto = $this->getSettings();

        // Uploads vor jeder Persistenz validieren und (bei SVG) sanitisieren
        $preparedLight   = $this->validateUploadIfPresent($dto->logoLightUpload, self::SLOT_LOGO_LIGHT, $errors);
        $preparedDark    = $this->validateUploadIfPresent($dto->logoDarkUpload, self::SLOT_LOGO_DARK, $errors);
        $preparedFavicon = $this->validateUploadIfPresent($dto->faviconUpload, self::SLOT_FAVICON, $errors);

        if ($errors !== []) {
            throw new ValidationException('Ungültige Eingaben oder Dateien in der Markenidentitäts-Konfiguration.', $errors);
        }

        $nextLogoLight = $oldDto->logoLightFile;
        $nextLogoDark  = $oldDto->logoDarkFile;
        $nextFavicon   = $oldDto->faviconFile;

        $filesToRemoveAfterCommit = [];

        if ($preparedLight !== null) {
            $newFilename = 'logo-light.' . $preparedLight['ext'];
            $this->writeBrandingAsset($newFilename, $preparedLight['content']);
            if ($oldDto->logoLightFile !== '' && $oldDto->logoLightFile !== $newFilename) {
                $filesToRemoveAfterCommit[] = $oldDto->logoLightFile;
            }
            $nextLogoLight = $newFilename;
        } elseif ($dto->removeLogoLight && $oldDto->logoLightFile !== '') {
            $filesToRemoveAfterCommit[] = $oldDto->logoLightFile;
            $nextLogoLight = '';
        }

        if ($preparedDark !== null) {
            $newFilename = 'logo-dark.' . $preparedDark['ext'];
            $this->writeBrandingAsset($newFilename, $preparedDark['content']);
            if ($oldDto->logoDarkFile !== '' && $oldDto->logoDarkFile !== $newFilename) {
                $filesToRemoveAfterCommit[] = $oldDto->logoDarkFile;
            }
            $nextLogoDark = $newFilename;
        } elseif ($dto->removeLogoDark && $oldDto->logoDarkFile !== '') {
            $filesToRemoveAfterCommit[] = $oldDto->logoDarkFile;
            $nextLogoDark = '';
        }

        if ($preparedFavicon !== null) {
            $newFilename = 'favicon.' . $preparedFavicon['ext'];
            $this->writeBrandingAsset($newFilename, $preparedFavicon['content']);
            if ($oldDto->faviconFile !== '' && $oldDto->faviconFile !== $newFilename) {
                $filesToRemoveAfterCommit[] = $oldDto->faviconFile;
            }
            $nextFavicon = $newFilename;
        } elseif ($dto->removeFavicon && $oldDto->faviconFile !== '') {
            $filesToRemoveAfterCommit[] = $oldDto->faviconFile;
            $nextFavicon = '';
        }

        $nowStr = $this->clock->now()->setTimezone($this->utc)->format('Y-m-d H:i:s');
        // „Powered by ServiceAnker“ im Footer bleibt stets aktiv (unabhängig vom Client-Input)
        $showPoweredBy = true;
        $pairs = [
            'appearance.brand_name'            => $appName,
            'appearance.brand_tagline'         => $tagline,
            'appearance.brand_logo_display'    => $dto->logoDisplayMode->value,
            'appearance.brand_show_powered_by' => '1',
            'appearance.brand_logo_light_file' => $nextLogoLight,
            'appearance.brand_logo_dark_file'  => $nextLogoDark,
            'appearance.brand_favicon_file'    => $nextFavicon,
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
                        action:      'appearance.branding.updated',
                        oldValues:   [
                            'brand_name'            => $oldDto->appName,
                            'brand_tagline'         => $oldDto->loginTagline,
                            'brand_logo_display'    => $oldDto->logoDisplayMode->value,
                            'brand_show_powered_by' => $oldDto->showPoweredBy,
                            'brand_logo_light_file' => $oldDto->logoLightFile,
                            'brand_logo_dark_file'  => $oldDto->logoDarkFile,
                            'brand_favicon_file'    => $oldDto->faviconFile,
                        ],
                        newValues:   [
                            'brand_name'            => $appName,
                            'brand_tagline'         => $tagline,
                            'brand_logo_display'    => $dto->logoDisplayMode->value,
                            'brand_show_powered_by' => $showPoweredBy,
                            'brand_logo_light_file' => $nextLogoLight,
                            'brand_logo_dark_file'  => $nextLogoDark,
                            'brand_favicon_file'    => $nextFavicon,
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

        foreach ($filesToRemoveAfterCommit as $obsoleteFile) {
            $this->deleteBrandingAssetIfInsideDir($obsoleteFile);
        }

        $savedDto = $this->buildDto($appName, $tagline, $dto->logoDisplayMode, $showPoweredBy, $nextLogoLight, $nextLogoDark, $nextFavicon);
        $this->writeBrandingCache($savedDto, $nowStr);

        return $savedDto;
    }

    // =========================================================================
    // 2. SICHERE ASSET-AUFLÖSUNG & DEMO-BEREINIGUNG
    // =========================================================================

    /**
     * Löst ein gespeichertes Branding-Asset mit striktem `realpath()`-Containment auf (F-116).
     *
     * @return array{path: string, mime: string, isSvg: bool}|null
     */
    public function resolveAssetFile(string $slot): ?array
    {
        if (!in_array($slot, [self::SLOT_LOGO_LIGHT, self::SLOT_LOGO_DARK, self::SLOT_FAVICON], true)) {
            return null;
        }

        $settings = $this->getSettings();
        $filename = match ($slot) {
            self::SLOT_LOGO_LIGHT => $settings->logoLightFile,
            self::SLOT_LOGO_DARK  => $settings->logoDarkFile,
            self::SLOT_FAVICON    => $settings->faviconFile,
        };

        $safeName = self::sanitizeStoredFilename($filename);
        if ($safeName === '') {
            return null;
        }

        $realBase = realpath($this->brandingDirPath);
        if ($realBase === false || !is_dir($realBase)) {
            return null;
        }

        $realTarget = realpath($realBase . DIRECTORY_SEPARATOR . $safeName);
        if ($realTarget === false || !is_file($realTarget) || !is_readable($realTarget)) {
            return null;
        }

        // Pfad-Containment gegen Directory-Traversal / Symlink-Ausbruch
        $expectedPrefix = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($realTarget, $expectedPrefix)) {
            return null;
        }

        $ext  = strtolower(pathinfo($realTarget, PATHINFO_EXTENSION));
        $mime = self::EXT_TO_MIME[$ext] ?? null;
        if ($mime === null) {
            return null;
        }

        return [
            'path'  => $realTarget,
            'mime'  => $mime,
            'isSvg' => $ext === 'svg',
        ];
    }

    /**
     * Entfernt sämtliche hochgeladenen Branding-Dateien im Demo-Reset (F-073 / F-116).
     */
    public function resetBrandingAssets(): void
    {
        $realBase = realpath($this->brandingDirPath);
        if ($realBase === false || !is_dir($realBase)) {
            return;
        }

        $entries = @scandir($realBase);
        if (!is_array($entries)) {
            return;
        }

        $expectedPrefix = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $candidate = $realBase . DIRECTORY_SEPARATOR . $entry;
            if (is_link($candidate)) {
                @unlink($candidate);
                continue;
            }
            $realTarget = realpath($candidate);
            if ($realTarget !== false && str_starts_with($realTarget, $expectedPrefix) && is_file($realTarget)) {
                @unlink($realTarget);
            }
        }
    }

    // =========================================================================
    // 3. INTERNE UPLOAD-VALIDIERUNG & LAUFZEIT-CACHE
    // =========================================================================

    /**
     * @param array<string, string> $errors
     * @return array{ext: string, content: string}|null
     */
    private function validateUploadIfPresent(?UploadedFileDto $upload, string $slot, array &$errors): ?array
    {
        if ($upload === null || $upload->isEmptyUpload()) {
            return null;
        }

        $fieldKey = 'brand_' . $slot;
        $maxBytes = ($slot === self::SLOT_FAVICON) ? self::MAX_FAVICON_BYTES : self::MAX_LOGO_BYTES;
        $maxKb    = (int) ($maxBytes / 1024);

        if (!$upload->isValidUpload() || !is_file($upload->tmpPath) || !is_readable($upload->tmpPath)) {
            $errors[$fieldKey] = 'Die hochgeladene Datei konnte nicht gelesen werden.';
            return null;
        }

        $actualSize = (int) (@filesize($upload->tmpPath) ?: 0);
        if ($actualSize <= 0 || $actualSize > $maxBytes) {
            $errors[$fieldKey] = "Die Datei darf maximal {$maxKb} KB groß sein.";
            return null;
        }

        $origExt = strtolower(pathinfo($upload->originalName, PATHINFO_EXTENSION));
        $allowedExts = ($slot === self::SLOT_FAVICON)
            ? ['ico', 'png', 'webp', 'svg']
            : ['png', 'webp', 'svg'];

        if (!in_array($origExt, $allowedExts, true)) {
            $errors[$fieldKey] = 'Nicht unterstütztes Dateiformat. Erlaubt sind: ' . strtoupper(implode(', ', $allowedExts)) . '.';
            return null;
        }

        $rawContent = @file_get_contents($upload->tmpPath);
        if (!is_string($rawContent) || $rawContent === '' || strlen($rawContent) > $maxBytes) {
            $errors[$fieldKey] = 'Die hochgeladene Datei konnte nicht vollständig eingelesen werden.';
            return null;
        }

        $detectedMime = $this->detectMimeType($upload->tmpPath, $rawContent);
        $resolvedExt  = self::MIME_TO_EXT[$detectedMime] ?? null;

        // SVG wird von manchen libmagic-Datenbanken als text/plain, text/xml oder application/xml erkannt
        if ($resolvedExt === null && $origExt === 'svg' && in_array($detectedMime, ['text/plain', 'text/xml', 'application/xml', 'text/html'], true)) {
            if (preg_match('/<svg\b/i', $rawContent) === 1) {
                $resolvedExt = 'svg';
            }
        }

        // ICO-Magic-Bytes: 00 00 01 00 (ICO)
        if ($resolvedExt === null && $slot === self::SLOT_FAVICON && $origExt === 'ico' && str_starts_with($rawContent, "\x00\x00\x01\x00")) {
            $resolvedExt = 'ico';
        }

        if ($resolvedExt === null || !in_array($resolvedExt, $allowedExts, true)) {
            $errors[$fieldKey] = 'Der Dateiinhalt entspricht keinem zulässigen Bildformat (' . strtoupper(implode(', ', $allowedExts)) . ').';
            return null;
        }

        if ($resolvedExt === 'svg') {
            try {
                $sanitizedSvg = SvgSanitizer::sanitize($rawContent, $maxBytes);
            } catch (ValidationException $e) {
                $errors[$fieldKey] = $e->getMessage();
                return null;
            }
            return [
                'ext'     => 'svg',
                'content' => $sanitizedSvg,
            ];
        }

        if ($resolvedExt === 'png' || $resolvedExt === 'webp') {
            $imgInfo = @getimagesizefromstring($rawContent);
            if (!is_array($imgInfo) || (int) ($imgInfo[0] ?? 0) <= 0 || (int) ($imgInfo[1] ?? 0) <= 0) {
                $errors[$fieldKey] = 'Die hochgeladene Bilddatei ist beschädigt oder kein gültiges PNG/WebP-Bild.';
                return null;
            }
            $expectedImgType = $resolvedExt === 'png' ? IMAGETYPE_PNG : IMAGETYPE_WEBP;
            if ((int) ($imgInfo[2] ?? 0) !== $expectedImgType) {
                $errors[$fieldKey] = 'Die Bild-Signatur stimmt nicht mit dem erkannten Format überein.';
                return null;
            }
        } elseif ($resolvedExt === 'ico') {
            if (strlen($rawContent) < 22 || !str_starts_with($rawContent, "\x00\x00\x01\x00")) {
                $errors[$fieldKey] = 'Die hochgeladene Favicon-Datei besitzt keinen gültigen ICO-Header.';
                return null;
            }
        }

        return [
            'ext'     => $resolvedExt,
            'content' => $rawContent,
        ];
    }

    private function detectMimeType(string $tmpPath, string $rawContent): string
    {
        if (class_exists(finfo::class)) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->buffer($rawContent);
            if (is_string($mime) && $mime !== '') {
                return strtolower(trim($mime));
            }
            $fileMime = $finfo->file($tmpPath);
            if (is_string($fileMime) && $fileMime !== '') {
                return strtolower(trim($fileMime));
            }
        }

        // Magic-Byte-Fallback
        if (str_starts_with($rawContent, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }
        if (strlen($rawContent) >= 12 && substr($rawContent, 0, 4) === 'RIFF' && substr($rawContent, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        if (str_starts_with($rawContent, "\x00\x00\x01\x00")) {
            return 'image/x-icon';
        }
        if (preg_match('/<svg\b/i', $rawContent) === 1) {
            return 'image/svg+xml';
        }

        return 'application/octet-stream';
    }

    private function writeBrandingAsset(string $filename, string $content): void
    {
        $safeName = self::sanitizeStoredFilename($filename);
        if ($safeName === '') {
            throw new ValidationException('Ungültiger Ziel-Dateiname für Branding-Asset.');
        }

        if (!is_dir($this->brandingDirPath) && !@mkdir($this->brandingDirPath, 0750, true) && !is_dir($this->brandingDirPath)) {
            throw new ValidationException('Das Branding-Speicherverzeichnis konnte nicht erstellt werden.');
        }

        $targetPath = $this->brandingDirPath . DIRECTORY_SEPARATOR . $safeName;
        if (is_link($targetPath)) {
            @unlink($targetPath);
        }

        $tmpPath = $targetPath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpPath, $content) === false) {
            throw new ValidationException('Die Branding-Datei konnte nicht gespeichert werden.');
        }
        @chmod($tmpPath, 0640);
        if (!@rename($tmpPath, $targetPath)) {
            @unlink($tmpPath);
            if (@file_put_contents($targetPath, $content) === false) {
                throw new ValidationException('Die Branding-Datei konnte nicht finalisiert werden.');
            }
            @chmod($targetPath, 0640);
        }
    }

    private function deleteBrandingAssetIfInsideDir(string $filename): void
    {
        $safeName = self::sanitizeStoredFilename($filename);
        if ($safeName === '') {
            return;
        }
        $realBase = realpath($this->brandingDirPath);
        if ($realBase === false) {
            return;
        }
        $candidate = $realBase . DIRECTORY_SEPARATOR . $safeName;
        $realTarget = realpath($candidate);
        $expectedPrefix = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($realTarget !== false && str_starts_with($realTarget, $expectedPrefix) && is_file($realTarget)) {
            @unlink($realTarget);
        }
    }

    private function buildDto(
        string $appName,
        string $tagline,
        BrandLogoDisplayMode $displayMode,
        bool $showPoweredBy,
        string $logoLightFile,
        string $logoDarkFile,
        string $faviconFile,
    ): BrandingSettingsDto {
        $lightExists   = $this->assetExists($logoLightFile);
        $darkExists    = $this->assetExists($logoDarkFile);
        $faviconExists = $this->assetExists($faviconFile);

        $logoLightUrl = $lightExists ? self::URL_LOGO_LIGHT . '?v=' . $this->assetVersion($logoLightFile) : '';
        $logoDarkUrl  = $darkExists ? self::URL_LOGO_DARK . '?v=' . $this->assetVersion($logoDarkFile) : '';
        $faviconUrl   = $faviconExists ? self::URL_FAVICON . '?v=' . $this->assetVersion($faviconFile) : self::DEFAULT_FAVICON_URL;

        return new BrandingSettingsDto(
            appName:            $appName !== '' ? $appName : self::DEFAULT_APP_NAME,
            loginTagline:       $tagline,
            logoDisplayMode:    $displayMode,
            showPoweredBy:      true,
            logoLightFile:      $lightExists ? $logoLightFile : '',
            logoDarkFile:       $darkExists ? $logoDarkFile : '',
            faviconFile:        $faviconExists ? $faviconFile : '',
            logoLightUrl:       $logoLightUrl,
            logoDarkUrl:        $logoDarkUrl,
            faviconUrl:         $faviconUrl,
            hasCustomAppName:   $appName !== '' && $appName !== self::DEFAULT_APP_NAME,
            hasCustomLogoLight: $lightExists,
            hasCustomLogoDark:  $darkExists,
            hasCustomFavicon:   $faviconExists,
        );
    }

    private function assetExists(string $filename): bool
    {
        $safe = self::sanitizeStoredFilename($filename);
        if ($safe === '') {
            return false;
        }
        $path = $this->brandingDirPath . DIRECTORY_SEPARATOR . $safe;
        return is_file($path) && is_readable($path);
    }

    private function assetVersion(string $filename): string
    {
        $safe = self::sanitizeStoredFilename($filename);
        if ($safe === '') {
            return '1';
        }
        $mtime = @filemtime($this->brandingDirPath . DIRECTORY_SEPARATOR . $safe);
        return $mtime !== false ? (string) $mtime : '1';
    }

    private function writeBrandingCache(BrandingSettingsDto $dto, string $updatedAt): void
    {
        $existing = [];
        if (is_file($this->cacheFilePath)) {
            $decoded = @json_decode((string) file_get_contents($this->cacheFilePath), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        $existing['branding'] = [
            'app_name'        => $dto->appName,
            'login_tagline'   => $dto->loginTagline,
            'logo_display'    => $dto->logoDisplayMode->value,
            'show_powered_by' => $dto->showPoweredBy,
            'logo_light_file' => $dto->logoLightFile,
            'logo_dark_file'  => $dto->logoDarkFile,
            'favicon_file'    => $dto->faviconFile,
            'updated_at'      => $updatedAt,
        ];

        $payload = json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($payload)) {
            return;
        }

        try {
            $dir = dirname($this->cacheFilePath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            if (!is_dir($dir)) {
                return;
            }
            $tmpPath = $this->cacheFilePath . '.tmp.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmpPath, $payload) !== false) {
                @chmod($tmpPath, 0640);
                if (!@rename($tmpPath, $this->cacheFilePath)) {
                    @unlink($tmpPath);
                    @file_put_contents($this->cacheFilePath, $payload);
                    @chmod($this->cacheFilePath, 0640);
                }
            }
        } catch (Throwable) {
            // Nicht-blockierend bei schreibgeschütztem Dateisystem
        }
    }

    private static function utf8Length(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        $count = preg_match_all('/./us', $value);
        return is_int($count) ? $count : strlen($value);
    }

    private static function sanitizeStoredFilename(string $filename): string
    {
        $trimmed = trim($filename);
        if ($trimmed === '') {
            return '';
        }
        return (bool) preg_match('/^(?:logo-light|logo-dark|favicon)\.(?:png|webp|svg|ico)$/', $trimmed)
            ? $trimmed
            : '';
    }
}
