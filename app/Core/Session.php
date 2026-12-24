<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $trustedProxies = trim((string) Env::get('TRUSTED_PROXIES', ''));
        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $forwardedProto = '';
        if ($trustedProxies !== '' && $remoteAddr !== '' && UrlSafetyValidator::ipMatchesAllowlist($remoteAddr, $trustedProxies)) {
            $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''), 2)[0]));
        }
        $appUrl = (string) Env::get('APP_URL', '');
        $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || $forwardedProto === 'https'
            || str_starts_with($appUrl, 'https://');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        $idleTimeout = self::idleTimeoutSeconds();
        ini_set('session.gc_maxlifetime', (string) max($idleTimeout, 1440));
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isSecure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        session_name('SERVICEANKER_SID');
        session_start();

        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    /**
     * Gibt das exklusive PHP-Session-Dateilock vor langlaufenden Netzwerk- oder Batch-Operationen frei,
     * sodass parallele Browser-Tabs und weitere Requests desselben Benutzers nicht blockiert werden.
     *
     * @return bool true wenn eine aktive Session geschlossen wurde und anschließend wieder geöffnet werden sollte
     */
    public static function releaseLock(): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
            return true;
        }
        return false;
    }

    /**
     * Öffnet eine zuvor per `releaseLock()` freigegebene Session wieder (z. B. zum Schreiben von Flash-Meldungen).
     */
    public static function reopen(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }
        session_name('SERVICEANKER_SID');
        @session_start();
    }

    /**
     * Führt einen langlaufenden Callback ohne gehaltenes Session-Dateilock aus und stellt die Session
     * im `finally`-Block zuverlässig wieder her.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function withUnlockedSession(callable $callback): mixed
    {
        $wasActive = self::releaseLock();
        try {
            return $callback();
        } finally {
            if ($wasActive) {
                self::reopen();
            }
        }
    }

    public static function idleTimeoutSeconds(): int
    {
        $raw = trim((string) Env::get('SESSION_IDLE_TIMEOUT', '3600'));
        if ($raw === '' || !ctype_digit($raw)) {
            return 3600;
        }
        $val = (int) $raw;
        return $val > 0 ? max(60, $val) : 3600;
    }

    public static function absoluteTimeoutSeconds(): int
    {
        $raw = trim((string) Env::get('SESSION_ABSOLUTE_TIMEOUT', '43200'));
        if ($raw === '' || !ctype_digit($raw)) {
            return 43200;
        }
        $val = (int) $raw;
        return $val > 0 ? max(300, $val) : 43200;
    }

    public static function markAuthenticated(?int $nowTs = null): void
    {
        $now = $nowTs ?? time();
        $_SESSION['auth_created_at'] = $now;
        $_SESSION['auth_last_activity'] = $now;
    }

    public static function touchActivity(?int $nowTs = null): void
    {
        $now = $nowTs ?? time();
        if (!isset($_SESSION['auth_created_at'])) {
            $_SESSION['auth_created_at'] = $now;
        }
        $_SESSION['auth_last_activity'] = $now;
    }

    /**
     * Prüft serverseitige Idle- und Absolute-Session-Timeouts.
     *
     * @return 'idle'|'absolute'|null Grund des Ablaufs oder null bei gültiger Sitzung
     */
    public static function checkExpiration(?int $nowTs = null): ?string
    {
        if (!self::has('user_id')) {
            return null;
        }

        $now = $nowTs ?? time();
        $createdAt = isset($_SESSION['auth_created_at']) ? (int) $_SESSION['auth_created_at'] : null;
        $lastActivity = isset($_SESSION['auth_last_activity']) ? (int) $_SESSION['auth_last_activity'] : null;

        if ($createdAt !== null && ($now - $createdAt) > self::absoluteTimeoutSeconds()) {
            return 'absolute';
        }

        if ($lastActivity !== null && ($now - $lastActivity) > self::idleTimeoutSeconds()) {
            return 'idle';
        }

        return null;
    }

    public static function getCsrfToken(): string
    {
        return (string)($_SESSION['csrf_token'] ?? '');
    }

    /**
     * Timing-sichere Prüfung eines übermittelten CSRF-Tokens gegen das Session-Token.
     */
    public static function verifyCsrfToken(string $token): bool
    {
        $sessionToken = self::getCsrfToken();

        return $sessionToken !== '' && $token !== '' && hash_equals($sessionToken, $token);
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?: '/',
                    'domain'   => $params['domain'] ?: '',
                    'secure'   => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Strict',
                ]
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Sensible Berechtigungen, die auch von Administratoren nicht pauschal
     * umgangen werden können, sondern explizit (unter Einhaltung des Vier-Augen-Prinzips)
     * zugewiesen sein müssen.
     */
    public const STRICT_PERMISSIONS = [
        'audit.view_ip',
        'approval.override',
    ];

    /**
     * Prüft, ob der eingeloggte Benutzer eine bestimmte Berechtigung (oder Admin-Rolle) besitzt.
     */
    public static function hasPermission(string $permissionSlug): bool
    {
        if (!self::has('user_id')) {
            return false;
        }

        // Im öffentlichen Demo-Modus (F-073) sind sensible Datenschutz-Rechte (audit.view_ip) strikt gesperrt
        if (DemoMode::isPermissionForbiddenInDemo($permissionSlug)) {
            return false;
        }

        $roleSlug = self::get('role_slug') ?? (self::get('user')['role_slug'] ?? '');
        if ($roleSlug === 'admin' && !in_array($permissionSlug, self::STRICT_PERMISSIONS, true)) {
            return true;
        }

        $permissions = (array) self::get('permissions', []);
        return in_array($permissionSlug, $permissions, true);
    }

    public static function userId(): ?int
    {
        $id = self::get('user_id');
        return $id !== null ? (int) $id : null;
    }

    /**
     * Prüft konsistent zu RevisorReadOnlyMiddleware, ob die aktive Sitzung eine
     * schreibgeschützte Revisor-Rolle (Systemrolle oder Custom-Rolle mit base_role=revisor) trägt (F-092).
     */
    public static function isReadOnlyRevisor(): bool
    {
        $sessionUser = (array) self::get('user', []);
        $roleSlug = (string) (self::get('role_slug') ?? ($sessionUser['role_slug'] ?? ''));
        $baseRole = (string) (self::get('base_role') ?? ($sessionUser['base_role'] ?? ''));

        return $roleSlug === 'revisor' || $baseRole === 'revisor';
    }

    public static function flash(string $type, ?string $message = null): ?string
    {
        if ($message === null) {
            return self::getFlash($type);
        }

        $flashes = (array) ($_SESSION['_flashes'] ?? []);
        $flashes[] = [
            'type'    => $type,
            'message' => $message,
        ];
        $_SESSION['_flashes'] = $flashes;
        return null;
    }

    public static function getFlash(string $type): ?string
    {
        $flashes = (array) ($_SESSION['_flashes'] ?? []);
        foreach ($flashes as $i => $flash) {
            if (is_array($flash) && ($flash['type'] ?? '') === $type) {
                unset($_SESSION['_flashes'][$i]);
                $_SESSION['_flashes'] = array_values($_SESSION['_flashes']);
                return (string) ($flash['message'] ?? '');
            }
        }
        return null;
    }

    /**
     * @return list<array{type: string, message: string}>
     */
    public static function pullFlashes(): array
    {
        /** @var list<array{type: string, message: string}> $flashes */
        $flashes = (array) ($_SESSION['_flashes'] ?? []);
        unset($_SESSION['_flashes']);
        return $flashes;
    }

    /**
     * Speichert eine einmalige Fehler-Modal-Meldung für den nächsten Seitenaufruf (F-066).
     */
    public static function flashErrorModal(
        int $statusCode,
        string $title,
        string $message,
        string $severity = 'danger'
    ): void {
        $_SESSION['_error_modal'] = [
            'code'     => $statusCode,
            'title'    => $title,
            'message'  => $message,
            'severity' => in_array($severity, ['danger', 'warning', 'info'], true) ? $severity : 'danger',
        ];
    }

    /**
     * Liest und entfernt eine vorgemerkte Fehler-Modal-Meldung atomar (F-066).
     *
     * @return array{code: int, title: string, message: string, severity: string}|null
     */
    public static function pullErrorModal(): ?array
    {
        $payload = $_SESSION['_error_modal'] ?? null;
        unset($_SESSION['_error_modal']);

        if (!is_array($payload) || !isset($payload['message'])) {
            return null;
        }

        $severity = (string) ($payload['severity'] ?? 'danger');

        return [
            'code'     => (int) ($payload['code'] ?? 0),
            'title'    => (string) ($payload['title'] ?? 'Fehler'),
            'message'  => (string) $payload['message'],
            'severity' => in_array($severity, ['danger', 'warning', 'info'], true) ? $severity : 'danger',
        ];
    }
}