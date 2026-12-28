<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    public const GUEST_CSRF_COOKIE_NAME = 'SERVICEANKER_GCSRF';
    private const GUEST_CSRF_TTL_SECONDS = 7200;

    private static ?string $requestGuestCsrfToken = null;

    /**
     * Ermittelt konsistent (inkl. TRUSTED_PROXIES und APP_URL=https://), ob Cookies mit Secure-Flag gesetzt werden.
     */
    public static function isHttpsRequest(): bool
    {
        $trustedProxies = trim((string) Env::get('TRUSTED_PROXIES', ''));
        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $forwardedProto = '';
        if ($trustedProxies !== '' && $remoteAddr !== '' && UrlSafetyValidator::ipMatchesAllowlist($remoteAddr, $trustedProxies)) {
            $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''), 2)[0]));
        }
        $appUrl = trim((string) Env::get('APP_URL', ''));
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || $forwardedProto === 'https'
            || str_starts_with(strtolower($appUrl), 'https://');
    }

    /**
     * Löst das Dateisystemziel für PHP's `files`-Session-Handler inkl. Sharding-Formaten
     * (`N;/path` und `N;MODE;/path`) exakt analog zu `ext/session/mod_files.c` auf.
     *
     * @return array{base_dir: string, target_dir: string, file_path: string, dir_depth: int}|null
     */
    public static function resolveSessionFileTarget(string $rawSid, ?string $rawSavePath = null): ?array
    {
        $sid = trim($rawSid);
        if ($sid === '' || preg_match('/^[a-zA-Z0-9,-]{22,128}$/', $sid) !== 1) {
            return null;
        }

        $savePath = $rawSavePath !== null
            ? trim($rawSavePath)
            : trim((string) session_save_path());
        if ($savePath === '' && $rawSavePath === null) {
            $savePath = trim((string) ini_get('session.save_path'));
        }

        $dirDepth = 0;
        if ($savePath !== '' && str_contains($savePath, ';')) {
            // PHP mod_files.c unterstützt "N;/path" und "N;MODE;/path" (Sharding über die ersten N SID-Zeichen)
            if (preg_match('/^\s*(\d+)\s*;(?:\s*[0-7]+\s*;)?(.*)$/', $savePath, $matches) === 1) {
                $dirDepth = (int) $matches[1];
                $savePath = trim($matches[2]);
            }
        }

        if ($savePath === '') {
            $savePath = trim((string) sys_get_temp_dir());
        }

        if ($savePath === '') {
            return null;
        }

        $baseDir = ($savePath === '/' || $savePath === '\\')
            ? $savePath
            : rtrim($savePath, '/\\');

        if ($baseDir === '' || $dirDepth > strlen($sid)) {
            return null;
        }

        $targetDir = $baseDir;
        for ($i = 0; $i < $dirDepth; $i++) {
            $targetDir = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $sid[$i];
        }

        return [
            'base_dir'   => $baseDir,
            'target_dir' => $targetDir,
            'file_path'  => rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . 'sess_' . $sid,
            'dir_depth'  => $dirDepth,
        ];
    }

    /**
     * Prüft vor Session::start(), ob ein mitgesendetes SERVICEANKER_SID-Cookie tatsächlich einer bestehenden
     * PHP-Sitzung entspricht (verhindert Disk-/Inode-DoS durch gefälschte Session-Cookies, H-02 / F-119).
     */
    public static function hasResumableSessionCookie(string $rawSid, ?string $rawSavePath = null): bool
    {
        $sid = trim($rawSid);
        if ($sid === '' || preg_match('/^[a-zA-Z0-9,-]{22,128}$/', $sid) !== 1) {
            return false;
        }

        if ($rawSavePath === null && strtolower((string) ini_get('session.save_handler')) !== 'files') {
            return true;
        }

        $target = self::resolveSessionFileTarget($sid, $rawSavePath);
        if ($target === null) {
            return false;
        }

        $baseDir = $target['base_dir'];
        // Bei open_basedir-Sperre oder fehlendem Ausführungsrecht im Userland fail-open für Resume
        if (!@is_dir($baseDir) || !@is_executable($baseDir)) {
            return true;
        }

        $targetDir = $target['target_dir'];
        if ($target['dir_depth'] > 0) {
            if (!@is_dir($targetDir)) {
                return false;
            }
            if (!@is_executable($targetDir)) {
                return true;
            }
        }

        return @is_file($target['file_path']);
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isSecure = self::isHttpsRequest();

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

    /**
     * Startet eine PHP-Session bei Bedarf erst beim ersten Schreibzugriff (Lazy Start, H-02 / F-119).
     */
    private static function ensureActiveForWrite(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }

        self::start();
    }

    public static function regenerate(): void
    {
        self::ensureActiveForWrite();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        self::clearGuestCsrfCookie();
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
        if (session_status() === PHP_SESSION_ACTIVE || !empty($_SESSION['csrf_token'])) {
            return (string) ($_SESSION['csrf_token'] ?? '');
        }

        return self::issueOrReuseGuestCsrfToken();
    }

    /**
     * Timing-sichere Prüfung eines übermittelten CSRF-Tokens gegen Session-Token
     * oder (für anonyme Gast-Formulare ohne PHP-Session-Datei) gegen das signierte Double-Submit-Cookie (H-02 / F-119).
     *
     * Bei öffentlichen Einstiegsformularen (z. B. `/demo/login`, `/login`) erlaubt `$allowGuestCookieFallback = true`
     * zusätzlich die Prüfung gegen das HMAC-signierte `SERVICEANKER_GCSRF`-Cookie, falls eine vorherige Cross-Site-Navigation
     * das `SameSite=Strict`-Session-Cookie auf `GET /login` zurückhielt und es erst beim Same-Site-`POST` wieder mitgesendet wird.
     */
    public static function verifyCsrfToken(string $token, ?int $nowTs = null, bool $allowGuestCookieFallback = false): bool
    {
        $submitted = trim($token);
        if ($submitted === '') {
            return false;
        }

        if (session_status() === PHP_SESSION_ACTIVE || !empty($_SESSION['csrf_token'])) {
            $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
            if ($sessionToken !== '' && hash_equals($sessionToken, $submitted)) {
                return true;
            }
            if (!$allowGuestCookieFallback) {
                return false;
            }
        }

        $cookieToken = trim((string) ($_COOKIE[self::GUEST_CSRF_COOKIE_NAME] ?? ''));
        if ($cookieToken === '' || !hash_equals($cookieToken, $submitted)) {
            return false;
        }

        return self::isValidSignedGuestCsrfToken($submitted, $nowTs);
    }

    /**
     * Setzt den per-Request-Gast-CSRF-Cache zurück (für deterministische Unit-Tests).
     */
    public static function resetGuestCsrfCacheForTests(): void
    {
        self::$requestGuestCsrfToken = null;
    }

    private static function issueOrReuseGuestCsrfToken(?int $nowTs = null): string
    {
        if (self::$requestGuestCsrfToken !== null) {
            return self::$requestGuestCsrfToken;
        }

        $now = $nowTs ?? time();
        $existingCookie = trim((string) ($_COOKIE[self::GUEST_CSRF_COOKIE_NAME] ?? ''));
        // Gültiges vorhandenes Gast-Cookie wiederverwenden (schützt parallele Gast-Tabs vor Token-Kollision)
        if ($existingCookie !== '' && self::isValidSignedGuestCsrfToken($existingCookie, $now + 600)) {
            self::$requestGuestCsrfToken = $existingCookie;
            return $existingCookie;
        }

        $expiresAt = $now + self::GUEST_CSRF_TTL_SECONDS;
        $rawPayload = bin2hex(random_bytes(16)) . '|' . $expiresAt;
        $encodedPayload = rtrim(strtr(base64_encode($rawPayload), '+/', '-_'), '=');
        $sig = Crypto::signHmac($encodedPayload, 'guest_csrf');
        $token = $encodedPayload . '.' . $sig;

        self::$requestGuestCsrfToken = $token;
        $_COOKIE[self::GUEST_CSRF_COOKIE_NAME] = $token;

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::GUEST_CSRF_COOKIE_NAME, $token, [
                'expires'  => $expiresAt,
                'path'     => '/',
                'domain'   => '',
                'secure'   => self::isHttpsRequest(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }

        return $token;
    }

    private static function isValidSignedGuestCsrfToken(string $token, ?int $nowTs = null): bool
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return false;
        }
        [$encodedPayload, $sig] = $parts;
        if (!Crypto::verifyHmac($encodedPayload, $sig, 'guest_csrf')) {
            return false;
        }

        $b64 = strtr($encodedPayload, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($b64, true);
        if (!is_string($decoded) || !str_contains($decoded, '|')) {
            return false;
        }

        [$nonce, $expiresRaw] = explode('|', $decoded, 2);
        if (strlen($nonce) < 16 || !ctype_digit($expiresRaw)) {
            return false;
        }

        return (int) $expiresRaw >= ($nowTs ?? time());
    }

    private static function clearGuestCsrfCookie(): void
    {
        self::$requestGuestCsrfToken = null;
        unset($_COOKIE[self::GUEST_CSRF_COOKIE_NAME]);
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::GUEST_CSRF_COOKIE_NAME, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'domain'   => '',
                'secure'   => self::isHttpsRequest(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function set(string $key, mixed $value): void
    {
        self::ensureActiveForWrite();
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

        self::ensureActiveForWrite();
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
        self::ensureActiveForWrite();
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