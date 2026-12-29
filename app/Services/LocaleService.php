<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\DemoMode;
use App\Core\Env;
use App\Core\LocaleRegistry;
use App\Core\Request;
use App\Core\RequestCache;
use App\Core\Session;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\LocaleManifestDto;
use App\DTOs\LocalizationSettingsDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateLocalizationSettingsDto;
use App\DTOs\UpdateUserLocaleDto;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\UserRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für Sprach- & Lokalisierungssteuerung in ServiceAnker (F-074).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Hybride Auflösungskette: Instanz-Standard (.env / `system_settings`) + persönliche `users.locale`
 *   + Cookie/Session (Gäste, Revisor & Demo-Modus) + optionale `Accept-Language`-Erkennung.
 * - Im Demo-Modus (`APP_DEMO_MODE=true`) werden niemals Demo-Benutzerkonten in der DB mutiert;
 *   Sprachwechsel erfolgen isoliert pro Besucher-Session/Cookie.
 * - Transaktionshoheit (Architekturregel 5) und Append-Only-Audit-Trail bei allen schreibenden Änderungen.
 */
final class LocaleService
{
    public const COOKIE_NAME            = 'serviceanker_locale';
    public const SESSION_KEY            = 'app_locale';
    public const SETTING_DEFAULT_LOCALE = 'app.default_locale';
    public const SETTING_ENABLED_LOCALES = 'app.enabled_locales';
    public const SETTING_DETECT_BROWSER = 'app.detect_browser_locale';

    private ClockInterface $clock;
    private ?PDO $pdo = null;
    private ?AuditLogRepository $auditLogRepository = null;
    private ?UserRepository $userRepository = null;
    private DateTimeZone $utc;

    public function __construct(
        ?PDO $pdo = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?UserRepository $userRepository = null,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
        $this->utc   = new DateTimeZone('UTC');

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

        if ($userRepository !== null) {
            $this->userRepository = $userRepository;
        } elseif ($this->pdo !== null) {
            $this->userRepository = new UserRepository($this->pdo);
        }
    }

    // =========================================================================
    // 1. KONFIGURATION LADEN & SPEICHERN
    // =========================================================================

    public function getSettings(): LocalizationSettingsDto
    {
        $installed = LocaleRegistry::all();
        $installedCodes = array_keys($installed);
        if ($installedCodes === []) {
            $installedCodes = [LocaleRegistry::DEFAULT_FALLBACK_LOCALE];
        }

        $envDefault = trim((string) Env::get('APP_LOCALE', LocaleRegistry::DEFAULT_FALLBACK_LOCALE));
        $defaultLocale = (LocaleRegistry::isValidCode($envDefault) && in_array($envDefault, $installedCodes, true))
            ? $envDefault
            : $installedCodes[0];

        $envEnabledRaw = trim((string) Env::get('APP_ENABLED_LOCALES', ''));
        $isEnvLocked   = false;
        $envEnabled    = [];
        if ($envEnabledRaw !== '') {
            foreach (explode(',', $envEnabledRaw) as $part) {
                $code = trim($part);
                if (LocaleRegistry::isValidCode($code) && in_array($code, $installedCodes, true) && !in_array($code, $envEnabled, true)) {
                    $envEnabled[] = $code;
                }
            }
            if ($envEnabled !== []) {
                $isEnvLocked = true;
            }
        }

        $dbDefault = null;
        $dbEnabled = null;
        $dbDetect  = null;

        if ($this->pdo !== null) {
            $rawRows = RequestCache::remember($this->pdo, 'locale.db_settings', function (): array {
                $rows = [];
                try {
                    $stmt = $this->pdo->query(
                        "SELECT `setting_key`, `setting_value` FROM `system_settings` WHERE `setting_key` IN (
                            'app.default_locale',
                            'app.enabled_locales',
                            'app.detect_browser_locale'
                        )"
                    );
                    if ($stmt !== false) {
                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            $k = (string) ($row['setting_key'] ?? '');
                            if ($k !== '') {
                                $rows[$k] = trim((string) ($row['setting_value'] ?? ''));
                            }
                        }
                    }
                } catch (Throwable) {
                    // Graceful fallback auf .env-Defaults bei noch nicht migrierter DB
                }
                return $rows;
            });

            foreach ($rawRows as $key => $val) {
                if ($key === self::SETTING_DEFAULT_LOCALE && LocaleRegistry::isValidCode($val) && in_array($val, $installedCodes, true)) {
                    $dbDefault = $val;
                } elseif ($key === self::SETTING_ENABLED_LOCALES && $val !== '') {
                    $decoded = json_decode($val, true);
                    if (is_array($decoded)) {
                        $parsed = [];
                        foreach ($decoded as $item) {
                            $c = trim((string) $item);
                            if (LocaleRegistry::isValidCode($c) && in_array($c, $installedCodes, true) && !in_array($c, $parsed, true)) {
                                $parsed[] = $c;
                            }
                        }
                        if ($parsed !== []) {
                            $dbEnabled = $parsed;
                        }
                    }
                } elseif ($key === self::SETTING_DETECT_BROWSER) {
                    $dbDetect = in_array(strtolower($val), ['1', 'true', 'yes', 'on'], true);
                }
            }
        }

        if ($dbDefault !== null) {
            $defaultLocale = $dbDefault;
        }

        if ($isEnvLocked) {
            $enabledLocales = $envEnabled;
            if (!in_array($defaultLocale, $enabledLocales, true)) {
                $defaultLocale = $enabledLocales[0];
            }
        } elseif ($dbEnabled !== null) {
            $enabledLocales = $dbEnabled;
            if (!in_array($defaultLocale, $enabledLocales, true)) {
                array_unshift($enabledLocales, $defaultLocale);
            }
        } else {
            // Standard ab M4-Go-Live (F-074): Deutsch und Englisch sind produktiv freigegeben,
            // sofern kein expliziter Admin- oder .env-Eintrag (`APP_ENABLED_LOCALES`) vorliegt.
            $enabledLocales = [$defaultLocale];
            foreach (['de', 'en'] as $goLiveCode) {
                if (in_array($goLiveCode, $installedCodes, true) && !in_array($goLiveCode, $enabledLocales, true)) {
                    $enabledLocales[] = $goLiveCode;
                }
            }
        }

        $detectBrowserLocale = $dbDetect ?? DemoMode::isEnabled();

        return new LocalizationSettingsDto(
            defaultLocale:            $defaultLocale,
            enabledLocales:           array_values($enabledLocales),
            detectBrowserLocale:      $detectBrowserLocale,
            isEnabledLocalesEnvLocked: $isEnvLocked,
        );
    }

    /**
     * @return array<string, LocaleManifestDto>
     */
    public function getEnabledManifests(): array
    {
        $settings  = $this->getSettings();
        $installed = LocaleRegistry::all();
        $result    = [];

        foreach ($settings->enabledLocales as $code) {
            if (isset($installed[$code])) {
                $result[$code] = $installed[$code];
            }
        }

        if ($result === []) {
            $fallback = LocaleRegistry::get(LocaleRegistry::DEFAULT_FALLBACK_LOCALE)
                ?? LocaleRegistry::defaultFallbackManifest();
            $result[$fallback->code] = $fallback;
        }

        return $result;
    }

    public function updateSettings(UpdateLocalizationSettingsDto $dto): LocalizationSettingsDto
    {
        if ($this->pdo === null || $this->auditLogRepository === null) {
            throw new ValidationException(Translator::trans('validation.locale.db_unavailable'));
        }

        $installed = LocaleRegistry::all();
        $defaultLocale = trim($dto->defaultLocale);
        if (!LocaleRegistry::isValidCode($defaultLocale) || !isset($installed[$defaultLocale])) {
            throw new ValidationException(Translator::trans('validation.locale.invalid_default'));
        }

        $previous = $this->getSettings();

        if ($previous->isEnabledLocalesEnvLocked) {
            $enabledLocales = $previous->enabledLocales;
            if (!in_array($defaultLocale, $enabledLocales, true)) {
                throw new ValidationException(Translator::trans('validation.locale.default_not_in_env_enabled'));
            }
        } else {
            $enabledLocales = [];
            foreach ($dto->enabledLocales as $rawCode) {
                $code = trim((string) $rawCode);
                if (LocaleRegistry::isValidCode($code) && isset($installed[$code]) && !in_array($code, $enabledLocales, true)) {
                    $enabledLocales[] = $code;
                }
            }
            if (!in_array($defaultLocale, $enabledLocales, true)) {
                array_unshift($enabledLocales, $defaultLocale);
            }
        }

        $nowUtc = $this->clock->now()->setTimezone($this->utc);
        $ts     = $nowUtc->format('Y-m-d H:i:s');
        $pairs  = [
            self::SETTING_DEFAULT_LOCALE  => $defaultLocale,
            self::SETTING_ENABLED_LOCALES => json_encode(array_values($enabledLocales), JSON_THROW_ON_ERROR),
            self::SETTING_DETECT_BROWSER  => $dto->detectBrowserLocale ? '1' : '0',
        ];

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key");
            $updStmt   = $this->pdo->prepare("UPDATE `system_settings` SET `setting_value` = :val, `updated_at` = :updated_at WHERE `setting_key` = :key");
            $insStmt   = $this->pdo->prepare("INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`) VALUES (:key, :val, :created_at, :updated_at)");

            foreach ($pairs as $k => $v) {
                $checkStmt->execute([':key' => $k]);
                $exists = (int) $checkStmt->fetchColumn() > 0;
                if ($exists) {
                    $updStmt->execute([
                        ':val'        => $v,
                        ':updated_at' => $ts,
                        ':key'        => $k,
                    ]);
                } else {
                    $insStmt->execute([
                        ':key'        => $k,
                        ':val'        => $v,
                        ':created_at' => $ts,
                        ':updated_at' => $ts,
                    ]);
                }
            }

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId > 0 ? $dto->actorUserId : null,
                entityType:  'system_settings',
                entityId:    0,
                action:      'localization_updated',
                oldValues:   [
                    'default_locale'        => $previous->defaultLocale,
                    'enabled_locales'       => $previous->enabledLocales,
                    'detect_browser_locale' => $previous->detectBrowserLocale,
                ],
                newValues:   [
                    'default_locale'        => $defaultLocale,
                    'enabled_locales'       => array_values($enabledLocales),
                    'detect_browser_locale' => $dto->detectBrowserLocale,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ), $nowUtc);

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        RequestCache::forget($this->pdo, 'locale.db_settings');
        return $this->getSettings();
    }

    // =========================================================================
    // 2. REQUEST-SPRACHAUFLÖSUNG & BENUTZERPRÄFERENZ
    // =========================================================================

    public function resolveRequestLocale(
        Request $request,
        ?int $userId = null,
        ?string $userDbLocale = null,
        ?string $roleSlug = null,
    ): string {
        $settings = $this->getSettings();
        $enabled  = $settings->enabledLocales;

        $isAllowed = static fn(?string $code): bool => $code !== null
            && LocaleRegistry::isValidCode($code)
            && in_array($code, $enabled, true)
            && LocaleRegistry::has($code);

        $sessionLocale = Session::get(self::SESSION_KEY);
        $sessionCode   = is_string($sessionLocale) ? trim($sessionLocale) : null;
        $cookieRaw     = $request->cookie(self::COOKIE_NAME);
        $cookieCode    = $cookieRaw !== null ? trim($cookieRaw) : null;

        // 1. Demo-Modus: strikt isoliert pro Besucher-Session/Cookie + Accept-Language
        if (DemoMode::isEnabled()) {
            if ($isAllowed($sessionCode)) {
                return (string) $sessionCode;
            }
            if ($isAllowed($cookieCode)) {
                return (string) $cookieCode;
            }
            if ($settings->detectBrowserLocale) {
                $detected = self::detectFromAcceptLanguage($request->header('Accept-Language'), $enabled);
                if ($isAllowed($detected)) {
                    return (string) $detected;
                }
            }

            return $settings->defaultLocale;
        }

        // 2. Authentifizierter Benutzer
        if ($userId !== null && $userId > 0) {
            $effectiveUserLocale = $userDbLocale;
            if ($effectiveUserLocale === null) {
                $sessionUser = Session::get('user');
                if (is_array($sessionUser) && array_key_exists('locale', $sessionUser)) {
                    $effectiveUserLocale = is_string($sessionUser['locale']) && trim($sessionUser['locale']) !== ''
                        ? trim($sessionUser['locale'])
                        : null;
                } elseif ($this->userRepository !== null) {
                    $effectiveUserLocale = $this->userRepository->findLocaleById($userId);
                }
            }

            if ($isAllowed($effectiveUserLocale)) {
                return (string) $effectiveUserLocale;
            }

            // Revisor speichert Anzeigesprache rein in Session/Cookie (Schreibschutz)
            if ($roleSlug === 'revisor') {
                if ($isAllowed($sessionCode)) {
                    return (string) $sessionCode;
                }
                if ($isAllowed($cookieCode)) {
                    return (string) $cookieCode;
                }
            }

            return $settings->defaultLocale;
        }

        // 3. Gast (unauthentifizierte Seiten: Login, Reset, MFA, CSAT, Status, Wartung)
        if ($isAllowed($cookieCode)) {
            return (string) $cookieCode;
        }
        if ($isAllowed($sessionCode)) {
            return (string) $sessionCode;
        }
        if ($settings->detectBrowserLocale) {
            $detected = self::detectFromAcceptLanguage($request->header('Accept-Language'), $enabled);
            if ($isAllowed($detected)) {
                return (string) $detected;
            }
        }

        return $settings->defaultLocale;
    }

    /**
     * Aktualisiert die persönliche Sprachpräferenz eines Benutzers (DB + Audit-Trail).
     * Im Demo-Modus oder für die schreibgeschützte Revisor-Rolle wird keine DB-Mutation durchgeführt.
     */
    public function updateUserLocale(UpdateUserLocaleDto $dto, string $roleSlug = ''): ?string
    {
        $settings = $this->getSettings();
        $target   = $dto->locale !== null ? trim($dto->locale) : null;
        if ($target === '') {
            $target = null;
        }

        if ($target !== null && (!LocaleRegistry::isValidCode($target) || !in_array($target, $settings->enabledLocales, true))) {
            throw new ValidationException(Translator::trans('validation.locale.not_enabled'));
        }

        // Im Demo-Modus oder für Revisoren keine DB-Mutation an geschützten Konten
        if (DemoMode::isEnabled() || $roleSlug === 'revisor') {
            return $target;
        }

        if ($this->pdo === null || $this->userRepository === null || $this->auditLogRepository === null) {
            return $target;
        }

        $oldLocale = $this->userRepository->findLocaleById($dto->userId);
        if ($oldLocale === $target) {
            return $target;
        }

        $nowUtc    = $this->clock->now()->setTimezone($this->utc);
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->userRepository->updateLocale($dto->userId, $target, $nowUtc);
            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId > 0 ? $dto->actorUserId : $dto->userId,
                entityType:  'user',
                entityId:    $dto->userId,
                action:      'locale_updated',
                oldValues:   ['locale' => $oldLocale],
                newValues:   ['locale' => $target],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ), $nowUtc);

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $target;
    }

    /**
     * Löst die bevorzugte Sprache eines beliebigen Benutzers (z. B. E-Mail-Empfänger) auf.
     */
    public function resolveUserEffectiveLocale(?string $userLocale): string
    {
        $settings = $this->getSettings();
        if ($userLocale !== null) {
            $clean = trim($userLocale);
            if (LocaleRegistry::isValidCode($clean) && in_array($clean, $settings->enabledLocales, true) && LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        return $settings->defaultLocale;
    }

    // =========================================================================
    // 3. ACCEPT-LANGUAGE-PARSER & ABDECKUNGSSTATISTIK
    // =========================================================================

    /**
     * Wertet einen RFC-9110 `Accept-Language`-Header gegen die aktivierten Sprachen aus.
     *
     * @param list<string> $enabledLocales
     */
    public static function detectFromAcceptLanguage(?string $header, array $enabledLocales): ?string
    {
        if ($header === null || trim($header) === '' || $enabledLocales === []) {
            return null;
        }

        $candidates = [];
        $index      = 0;
        foreach (explode(',', $header) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            $segments = explode(';', $part);
            $tag      = trim($segments[0]);
            if ($tag === '' || $tag === '*') {
                continue;
            }

            $quality = 1.0;
            foreach (array_slice($segments, 1) as $param) {
                $param = trim($param);
                if (preg_match('/^q\s*=\s*([01](?:\.\d{1,3})?)$/i', $param, $m) === 1) {
                    $quality = (float) $m[1];
                    break;
                }
            }

            if ($quality <= 0.0) {
                continue;
            }

            $candidates[] = [
                'tag'     => $tag,
                'quality' => $quality,
                'order'   => $index++,
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['quality'] !== $b['quality']) {
                return $b['quality'] <=> $a['quality'];
            }
            return $a['order'] <=> $b['order'];
        });

        $enabledLower = [];
        foreach ($enabledLocales as $code) {
            $enabledLower[strtolower($code)] = $code;
        }

        foreach ($candidates as $candidate) {
            $normalized = strtolower(str_replace('_', '-', $candidate['tag']));
            if (isset($enabledLower[$normalized])) {
                return $enabledLower[$normalized];
            }

            $primary = explode('-', $normalized, 2)[0];
            if (isset($enabledLower[$primary])) {
                return $enabledLower[$primary];
            }
        }

        return null;
    }

    /**
     * Berechnet pro installiertem Sprachpaket die Schlüsselabdeckung im Vergleich zu `de`.
     *
     * @return array<string, array{manifest: LocaleManifestDto, translatedKeys: int, referenceKeys: int, coveragePercent: int}>
     */
    public function getLocaleCoverageStats(): array
    {
        $installed  = LocaleRegistry::all();
        $refLocale  = LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
        $refDomains = LocaleRegistry::listDomains($refLocale);

        $refKeyMap = [];
        foreach ($refDomains as $domain) {
            foreach (Translator::flattenCatalog(LocaleRegistry::loadDomain($refLocale, $domain)) as $k => $v) {
                if (trim($v) !== '') {
                    $refKeyMap[$domain . '.' . $k] = true;
                }
            }
        }
        $totalRefKeys = count($refKeyMap);

        $stats = [];
        foreach ($installed as $code => $manifest) {
            if ($code === $refLocale) {
                $stats[$code] = [
                    'manifest'        => $manifest,
                    'translatedKeys'  => $totalRefKeys,
                    'referenceKeys'   => $totalRefKeys,
                    'coveragePercent' => 100,
                ];
                continue;
            }

            $translated = 0;
            foreach ($refDomains as $domain) {
                foreach (Translator::flattenCatalog(LocaleRegistry::loadDomain($code, $domain)) as $k => $v) {
                    $full = $domain . '.' . $k;
                    if (isset($refKeyMap[$full]) && trim($v) !== '') {
                        $translated++;
                    }
                }
            }

            $percent = $totalRefKeys > 0
                ? (int) floor(($translated / $totalRefKeys) * 100)
                : 100;

            $stats[$code] = [
                'manifest'        => $manifest,
                'translatedKeys'  => $translated,
                'referenceKeys'   => $totalRefKeys,
                'coveragePercent' => $percent,
            ];
        }

        return $stats;
    }
}
