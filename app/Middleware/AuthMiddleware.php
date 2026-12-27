<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Repositories\UserRepository;
use Throwable;

final class AuthMiddleware implements MiddlewareInterface
{
    public const INTENDED_URL_SESSION_KEY = 'intended_url';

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
        if ($userRepo === null) {
            try {
                $userRepo = new UserRepository(Database::getConnection());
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

        // Aktuelle Rolle (echter Slug getrennt von Basisrolle), Berechtigungen und Benutzer-Snapshot synchronisieren
        Session::set('role_id', $user->roleId);
        Session::set('role_slug', $user->roleSlug);
        Session::set('role_name', $user->roleName);
        Session::set('base_role', $user->role->value);
        Session::set('permissions', \App\Core\DemoMode::filterRuntimePermissions(
            $userRepo->findPermissionSlugsByRoleId($user->roleId)
        ));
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
            || $path === '/api/broadcasts/active';
    }

    /**
     * Speichert die aufgerufene URI für eine spätere Weiterleitung nach erfolgreichem Login.
     * Nur GET-Anfragen (keine API-/Zustandsänderungen) und sichere relative Zielpfade werden gemerkt.
     */
    public static function rememberIntendedUrl(Request $request): void
    {
        if ($request->method() !== 'GET' || $request->wantsJson()) {
            return;
        }

        $uri = $request->uri();
        if (self::isSafeRedirectUrl($uri)) {
            Session::set(self::INTENDED_URL_SESSION_KEY, $uri);
        }
    }

    /**
     * Liest die gemerkte Ziel-URL atomar aus der Session, entfernt sie und validiert sie gegen Open-Redirects.
     */
    public static function consumeIntendedUrl(string $default = '/'): string
    {
        $url = Session::get(self::INTENDED_URL_SESSION_KEY);
        Session::remove(self::INTENDED_URL_SESSION_KEY);

        if (is_string($url) && self::isSafeRedirectUrl($url)) {
            return $url;
        }

        return $default;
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
