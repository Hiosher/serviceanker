<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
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

        // Live-Session-Revalidierung gegen Datenbank (sofortige Sperrung, Passwort-Invalidierung & RBAC-Sync)
        $userRepo = $this->userRepository;
        if ($userRepo === null && Database::hasConnection()) {
            try {
                $userRepo = new UserRepository(Database::getConnection());
            } catch (Throwable) {
                $userRepo = null;
            }
        }

        if ($userRepo !== null) {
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

            // Aktuelle Rolle und Berechtigungen synchronisieren
            Session::set('role_id', $user->roleId);
            Session::set('role_slug', $user->roleSlug ?? $user->role->value);
            Session::set('role_name', $user->roleName);
            Session::set('base_role', $user->role->value);
            Session::set('permissions', $userRepo->findPermissionSlugsByRoleId($user->roleId));
            Session::set('must_change_password', $user->mustChangePassword);
        }

        if ((bool) Session::get('must_change_password', false) === true) {
            $path = $request->path();
            if (!in_array($path, self::MUST_CHANGE_PASSWORD_ALLOWED_PATHS, true)) {
                if ($request->wantsJson()) {
                    Response::abort($request, 403, 'Bitte ändere zuerst dein Initial-Passwort im Profilbereich.');
                }
                Session::flash('warning', 'Bitte ändere zuerst dein Passwort, bevor du weitere Bereiche nutzt.');
                Response::redirect('/profile');
            }
        }

        return $next($request);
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
