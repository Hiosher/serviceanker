<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\RequestCache;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Repositories\UserRepository;
use Throwable;

final class AuthMiddleware implements MiddlewareInterface
{
    public const INTENDED_URL_SESSION_KEY = 'intended_url';
    public const INTENDED_URL_COOKIE_NAME = 'SERVICEANKER_INTENDED';
    private const INTENDED_URL_COOKIE_TTL = 300;

    private const MUST_CHANGE_PASSWORD_ALLOWED_PATHS = [
        '/profile',
        '/profile/password',
        '/logout',
    ];

    public function __construct(
        private readonly ?UserRepository $userRepository = null
    ) {}

    public function handle(Request $request, callable $next): mixed
    {
        if (!Session::has('user_id')) {
            if ($request->wantsJson()) {
                Response::abort($request, 401, 'Sitzung abgelaufen. Bitte neu anmelden.');
            }

            self::rememberIntendedUrl($request);
            Response::redirect('/login');
        }

        // Serverseitige Idle- und Absolute-Session-Timeouts prüfen (MED-02)
        $expiredReason = Session::checkExpiration();
        if ($expiredReason !== null) {
            Session::destroy();
            if ($request->wantsJson()) {
                Response::abort($request, 401, 'Sitzung abgelaufen. Bitte neu anmelden.');
            }
            Session::start();
            self::rememberIntendedUrl($request);
            Session::flash('warning', 'Deine Sitzung ist aus Sicherheitsgründen abgelaufen. Bitte melde dich erneut an.');
            Response::redirect('/login');
        }

        // Live-Session-Revalidierung gegen Datenbank (Fail-Closed: keine Umgehung bei fehlender DB-Verbindung, LOW-01)
        $userRepo = $this->userRepository;
        $livePdo = null;
        if ($userRepo === null) {
            try {
                $livePdo = Database::getConnection();
                $userRepo = new UserRepository($livePdo);
            } catch (Throwable $e) {
                error_log('[Security/AuthMiddleware] DB revalidation unavailable (fail-closed): ' . $e->getMessage());
                Response::abort($request, 503, 'Authentifizierungsdienst vorübergehend nicht verfügbar.');
            }
        }

        $userId = (int) Session::get('user_id');
        $user = $userRepo->findById($userId);
        if ($user === null || !$user->isActive || $user->isAnonymized) {
            Session::destroy();
            if ($request->wantsJson()) {
                Response::abort($request, 401, 'Benutzerkonto ist deaktiviert oder nicht mehr gültig.');
            }
            Response::redirect('/login');
        }

        $storedPwdSig = Session::get('auth_password_sig');
        if (is_string($storedPwdSig) && $storedPwdSig !== '') {
            $currentPwdSig = hash('sha256', $user->passwordHash);
            if (!hash_equals($storedPwdSig, $currentPwdSig)) {
                Session::destroy();
                if ($request->wantsJson()) {
                    Response::abort($request, 401, 'Passwort wurde geändert. Bitte erneut anmelden.');
                }
                Response::redirect('/login');
            }
        }

        $rawPermissions = $userRepo->findPermissionSlugsByRoleId($user->roleId);
        $filteredPermissions = \App\Core\DemoMode::filterRuntimePermissions($rawPermissions);

        // Live geprüfte Benutzer- & Berechtigungsdaten ausschließlich für den laufenden Request bereitstellen (F-123)
        if ($livePdo !== null) {
            RequestCache::set($livePdo, 'auth.live_user.' . $userId, [
                'user'        => $user,
                'permissions' => $filteredPermissions,
            ]);
        }

        // Aktuelle Rolle (echter Slug getrennt von Basisrolle), Berechtigungen und Benutzer-Snapshot synchronisieren
        Session::set('role_id', $user->roleId);
        Session::set('role_slug', $user->roleSlug);
        Session::set('role_name', $user->roleName);
        Session::set('base_role', $user->role->value);
        Session::set('permissions', $filteredPermissions);
        Session::set('must_change_password', $user->mustChangePassword);
        Session::set('user', [
            'id'         => $user->id,
            'username'   => $user->username,
            'email'      => $user->email,
            'full_name'  => $user->fullName(),
            'role_slug'  => $user->roleSlug,
            'role_label' => $user->roleName !== '' ? $user->roleName : $user->role->label(),
            'department' => $user->department,
            'locale'     => $user->locale,
        ]);

        // Revisor-Schreibschutz direkt NACH Live-DB-Rollensync erzwingen (verhindert Stale-Session-Bypass, MED-01)
        RevisorReadOnlyMiddleware::enforce($request);

        // Idle-Timer nur bei aktiven Benutzeraktionen aktualisieren (Hintergrund-Polls verlängern Sitzungen nicht)
        if (!self::isBackgroundPollPath($request->path())) {
            Session::touchActivity();
        } elseif (!Session::has('auth_created_at')) {
            Session::markAuthenticated();
        }

        if ((bool) Session::get('must_change_password', false) === true) {
            $path = $request->path();
            if (!in_array($path, self::MUST_CHANGE_PASSWORD_ALLOWED_PATHS, true)) {
                if ($request->wantsJson()) {
                    Response::abort($request, 403, Translator::trans('auth.middleware.must_change_password_json'));
                }
                Session::flash('warning', Translator::trans('auth.middleware.must_change_password_flash'));
                Response::redirect('/profile');
            }
        }

        return $next($request);
    }

    private static function isBackgroundPollPath(string $path): bool
    {
        return preg_match('#^/api/tickets/\d+/heartbeat$#', $path) === 1
            || str_starts_with($path, '/api/notifications/')
            || $path === '/api/status/active'
            || $path === '/api/broadcasts/active'
            || $path === '/api/admin/logs/tail';
    }

    /**
     * Speichert die aufgerufene URI für eine spätere Weiterleitung nach erfolgreichem Login.
     * Ohne aktive Session wird ein kurzlebiges, signiertes HttpOnly-Cookie statt einer neuen
     * Session-Datei auf Platte geschrieben (Schutz vor Session-DoS, H-02 / F-119).
     */
    public static function rememberIntendedUrl(Request $request): void
    {
        if ($request->method() !== 'GET' || $request->wantsJson()) {
            return;
        }

        self::rememberIntendedTarget($request->uri());
    }

    /**
     * Merkt eine sichere relative Ziel-URI für die Weiterleitung nach dem Login,
     * ohne bei anonymen Anfragen eine PHP-Session auf Platte zu erzeugen (H-02 / F-119).
     */
    public static function rememberIntendedTarget(string $uri): void
    {
        if (!self::isSafeRedirectUrl($uri)) {
            return;
        }

        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            Session::set(self::INTENDED_URL_SESSION_KEY, $uri);
            return;
        }

        self::writeIntendedUrlCookie($uri);
    }

    /**
     * Liest die gemerkte Ziel-URL atomar aus Session oder signiertem Kurzzeit-Cookie,
     * entfernt sie und validiert sie gegen Open-Redirects.
     */
    public static function consumeIntendedUrl(string $default = '/'): string
    {
        $url = Session::get(self::INTENDED_URL_SESSION_KEY);
        Session::remove(self::INTENDED_URL_SESSION_KEY);

        if (is_string($url) && self::isSafeRedirectUrl($url)) {
            self::clearIntendedUrlCookie();
            return $url;
        }

        $cookieUrl = self::readAndClearIntendedUrlCookie();
        if ($cookieUrl !== null && self::isSafeRedirectUrl($cookieUrl)) {
            return $cookieUrl;
        }

        return $default;
    }

    public static function buildSignedIntendedUrlCookieValue(string $uri, ?int $nowTs = null): string
    {
        $expiresAt = ($nowTs ?? time()) + self::INTENDED_URL_COOKIE_TTL;
        $rawPayload = $expiresAt . '|' . $uri;
        $encoded = rtrim(strtr(base64_encode($rawPayload), '+/', '-_'), '=');
        $sig = Crypto::signHmac($encoded, 'intended_url');
        return $encoded . '.' . $sig;
    }

    public static function verifySignedIntendedUrlCookieValue(string $cookieValue, ?int $nowTs = null): ?string
    {
        $parts = explode('.', trim($cookieValue), 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }
        [$encoded, $sig] = $parts;
        if (!Crypto::verifyHmac($encoded, $sig, 'intended_url')) {
            return null;
        }

        $b64 = strtr($encoded, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($b64, true);
        if (!is_string($decoded) || !str_contains($decoded, '|')) {
            return null;
        }

        [$expiresRaw, $uri] = explode('|', $decoded, 2);
        if (!ctype_digit($expiresRaw) || (int) $expiresRaw < ($nowTs ?? time())) {
            return null;
        }

        return self::isSafeRedirectUrl($uri) ? $uri : null;
    }

    private static function writeIntendedUrlCookie(string $uri): void
    {
        $value = self::buildSignedIntendedUrlCookieValue($uri);
        $_COOKIE[self::INTENDED_URL_COOKIE_NAME] = $value;
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::INTENDED_URL_COOKIE_NAME, $value, [
                'expires'  => time() + self::INTENDED_URL_COOKIE_TTL,
                'path'     => '/',
                'domain'   => '',
                'secure'   => Session::isHttpsRequest(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    private static function readAndClearIntendedUrlCookie(): ?string
    {
        $raw = (string) ($_COOKIE[self::INTENDED_URL_COOKIE_NAME] ?? '');
        self::clearIntendedUrlCookie();
        if ($raw === '') {
            return null;
        }
        return self::verifySignedIntendedUrlCookieValue($raw);
    }

    private static function clearIntendedUrlCookie(): void
    {
        unset($_COOKIE[self::INTENDED_URL_COOKIE_NAME]);
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::INTENDED_URL_COOKIE_NAME, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'domain'   => '',
                'secure'   => Session::isHttpsRequest(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    /**
     * Prüft, ob eine URL ein sicherer, anwendungs-interner relativer Pfad ist (Schutz vor CWE-601 Open Redirect).
     */
    public static function isSafeRedirectUrl(string $url): bool
    {
        $url = trim($url);

        // Mindestlänge & Maximallänge (verhindert Puffer-Anomalien und leere Werte)
        if ($url === '' || strlen($url) > 2048) {
            return false;
        }

        // Header Injection / CR-LF Splitting / Control-Character Schutz (inkl. Tab/VT/FF)
        if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        // Muss zwingend mit führendem Slash beginnen (relativer interner Pfad)
        if (!str_starts_with($url, '/')) {
            return false;
        }

        // Verbiete protokoll-relative URLs wie "//evil.com" oder "/\evil.com"
        if (str_starts_with($url, '//') || str_starts_with($url, '/\\') || str_starts_with($url, '/%5c') || str_starts_with($url, '/%5C')) {
            return false;
        }

        // Parse URL Struktur
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }

        // Kein Schema (http, https, javascript, data etc.) und kein Host erlaubt
        if (isset($parts['scheme']) || isset($parts['host'])) {
            return false;
        }

        // Keine Weiterleitungen auf Auth- / Abmelde-Routen
        $path = rtrim($parts['path'] ?? '', '/');
        $lowerPath = strtolower($path);
        if ($lowerPath === '/login' || $lowerPath === '/logout' || str_starts_with($lowerPath, '/auth/')) {
            return false;
        }

        return true;
    }
}
