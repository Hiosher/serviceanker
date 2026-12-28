<?php
declare(strict_types=1);

namespace App\Core;

use App\DTOs\UploadedFileDto;

final class Request
{
    private const MAX_JSON_BODY_BYTES = 5_242_880; // 5 MB (SA-M18)
    private const DEV_OR_TEST_ENVIRONMENTS = ['local', 'dev', 'development', 'testing'];

    private array $jsonPayload = [];
    private array $routeParams = [];
    private ?string $rawBodyCache = null;

    /**
     * @var array<string, mixed>
     */
    public array $server = [];

    public function __construct()
    {
        $this->server = &$_SERVER;

        $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($contentType, 'application/json') || str_contains($contentType, 'application/scim+json')) {
            $raw = $this->rawBody(self::MAX_JSON_BODY_BYTES);
            if ($raw !== '' && strlen($raw) <= self::MAX_JSON_BODY_BYTES) {
                $decoded = json_decode($raw, true, 64);
                if (is_array($decoded)) {
                    $this->jsonPayload = $decoded;
                }
            }
        }
    }

    /**
     * Liest den HTTP-Request-Body größenbegrenzt ein (SA-M18: Schutz vor RAM-DoS bei übergroßen Payloads).
     */
    public function rawBody(int $maxBytes = self::MAX_JSON_BODY_BYTES): string
    {
        if ($this->rawBodyCache !== null) {
            return strlen($this->rawBodyCache) > $maxBytes
                ? substr($this->rawBodyCache, 0, $maxBytes + 1)
                : $this->rawBodyCache;
        }
        $limit = max(1, $maxBytes);
        $raw = file_get_contents('php://input', false, null, 0, $limit + 1);
        $this->rawBodyCache = is_string($raw) ? $raw : '';
        return $this->rawBodyCache;
    }

    public static function capture(): self
    {
        return new self();
    }

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function path(): string
    {
        $uri = $_SERVER['REQUEST_URI']
            ?? $_SERVER['HTTP_X_ORIGINAL_URL']
            ?? $_SERVER['UNENCODED_URL']
            ?? '/';
        $path = parse_url((string) $uri, PHP_URL_PATH);
        $path = is_string($path) ? rtrim($path, '/') : '/';
        return $path === '' ? '/' : $path;
    }

    public function isStateChanging(): bool
    {
        return in_array($this->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    public function expectsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xhr = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        return str_contains($accept, 'application/json')
            || strtolower($xhr) === 'xmlhttprequest'
            || str_starts_with($this->path(), '/api/');
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $_GET;
        }

        return $_GET[$key] ?? $default;
    }

    public function cookie(string $key, ?string $default = null): ?string
    {
        if (!isset($_COOKIE[$key]) || !is_scalar($_COOKIE[$key])) {
            return $default;
        }

        return (string) $_COOKIE[$key];
    }

    public function post(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return !empty($this->jsonPayload) ? $this->jsonPayload : $_POST;
        }

        return $this->jsonPayload[$key] ?? $_POST[$key] ?? $default;
    }

    public function server(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->server;
        }

        return $this->server[$key] ?? $_SERVER[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->jsonPayload[$key]
            ?? $_POST[$key]
            ?? $_GET[$key]
            ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->jsonPayload)
            || array_key_exists($key, $_POST)
            || array_key_exists($key, $_GET);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($_GET, $_POST, $this->jsonPayload);
    }

    /**
     * Kapselt $_FILES typsicher als UploadedFileDto (Architekturregel 1 & 8).
     */
    public function file(string $key): ?UploadedFileDto
    {
        if (!isset($_FILES[$key]) || !is_array($_FILES[$key])) {
            return null;
        }

        $fileData = $_FILES[$key];
        $errorCode = (int) ($fileData['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return new UploadedFileDto(
            originalName: (string) ($fileData['name'] ?? ''),
            tmpPath:      (string) ($fileData['tmp_name'] ?? ''),
            sizeBytes:    (int) ($fileData['size'] ?? 0),
            errorCode:    $errorCode,
        );
    }

    public function header(string $name): ?string
    {
        $normalized = strtoupper(str_replace('-', '_', $name));
        $serverKey = 'HTTP_' . $normalized;
        if (isset($_SERVER[$serverKey]) && $_SERVER[$serverKey] !== '') {
            return (string) $_SERVER[$serverKey];
        }

        $redirectKey = 'REDIRECT_HTTP_' . $normalized;
        if (isset($_SERVER[$redirectKey]) && $_SERVER[$redirectKey] !== '') {
            return (string) $_SERVER[$redirectKey];
        }

        if (($normalized === 'CONTENT_TYPE' || $normalized === 'CONTENT_LENGTH') && isset($_SERVER[$normalized])) {
            return (string) $_SERVER[$normalized];
        }

        return null;
    }

    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function routeParam(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    public function wantsJson(): bool
    {
        return $this->expectsJson();
    }

    public function isAjax(): bool
    {
        return $this->expectsJson();
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    public function remoteAddr(): string
    {
        return (string) ($this->server('REMOTE_ADDR') ?? '0.0.0.0');
    }

    public function ip(): string
    {
        $remoteAddr = $this->remoteAddr();
        if (!$this->isFromTrustedProxy()) {
            return $remoteAddr;
        }

        $trusted = trim((string) Env::get('TRUSTED_PROXIES', ''));
        $xff = trim((string) ($this->server('HTTP_X_FORWARDED_FOR') ?? ''));
        if ($xff === '') {
            return $remoteAddr;
        }

        // Right-most non-trusted hop aus X-Forwarded-For auflösen (Schutz vor Client-seitigem XFF-Spoofing)
        $hops = array_reverse(array_map('trim', explode(',', $xff)));
        foreach ($hops as $hop) {
            if ($hop === '' || filter_var($hop, FILTER_VALIDATE_IP) === false) {
                continue;
            }
            if (!UrlSafetyValidator::ipMatchesAllowlist($hop, $trusted)) {
                return $hop;
            }
        }

        return $remoteAddr;
    }

    public function userAgent(): string
    {
        return substr((string) ($this->server('HTTP_USER_AGENT') ?? 'Unknown'), 0, 255);
    }

    public function isFromTrustedProxy(): bool
    {
        $trusted = trim((string) Env::get('TRUSTED_PROXIES', ''));
        if ($trusted === '') {
            return false;
        }

        return UrlSafetyValidator::ipMatchesAllowlist($this->remoteAddr(), $trusted);
    }

    public function isSecure(): bool
    {
        $https = $this->server('HTTPS');
        if ($https !== null && strtolower((string) $https) !== 'off' && (string) $https !== '') {
            return true;
        }

        // Proxy-Header nur akzeptieren, wenn die direkte Verbindung von einem vertrauenswürdigen Reverse Proxy stammt
        if ($this->isFromTrustedProxy()) {
            $forwardedProto = $this->server('HTTP_X_FORWARDED_PROTO');
            if ($forwardedProto !== null) {
                $firstProto = strtolower(trim(explode(',', (string) $forwardedProto, 2)[0]));
                if ($firstProto === 'https') {
                    return true;
                }
            }

            $frontEndHttps = $this->server('HTTP_FRONT_END_HTTPS');
            if ($frontEndHttps !== null && strtolower((string) $frontEndHttps) !== 'off' && (string) $frontEndHttps !== '') {
                return true;
            }
        }

        $serverPort = $this->server('SERVER_PORT');
        if ($serverPort !== null && (int) $serverPort === 443) {
            return true;
        }

        return false;
    }

    public function scheme(): string
    {
        return $this->isSecure() ? 'https' : 'http';
    }

    public function host(): string
    {
        $canonicalAppHost = $this->resolveCanonicalAppUrlHost();
        $rawHost = trim((string) ($this->server('HTTP_HOST') ?? $this->server('SERVER_NAME') ?? ''));
        $isSyntacticallyValid = $rawHost !== ''
            && strpbrk($rawHost, "\r\n\0/\\@ \t") === false
            && preg_match('/^(?:\[[0-9a-fA-F:]+\]|[a-zA-Z0-9.-]+)(?::\d{1,5})?$/', $rawHost) === 1;

        $trustedHosts = trim((string) Env::get('TRUSTED_HOSTS', ''));
        if ($trustedHosts !== '') {
            $allowed = array_values(array_filter(array_map(
                static fn(string $h): string => strtolower(trim($h)),
                explode(',', $trustedHosts)
            )));
            if ($isSyntacticallyValid) {
                $lowerRaw = strtolower($rawHost);
                $hostWithoutPort = strtolower(self::stripPort($rawHost));
                if (in_array($lowerRaw, $allowed, true) || in_array($hostWithoutPort, $allowed, true)) {
                    return $rawHost;
                }
            }

            return $canonicalAppHost ?? ($allowed[0] ?? 'localhost');
        }

        // Fail-Closed außerhalb von Dev-/Test-Umgebungen: niemals unvalidierten Host-Header spiegeln (L-01 / F-119)
        $appEnv = strtolower(trim((string) Env::get('APP_ENV', 'production')));
        if (!in_array($appEnv, self::DEV_OR_TEST_ENVIRONMENTS, true)) {
            return $canonicalAppHost ?? 'localhost';
        }

        if ($isSyntacticallyValid) {
            return $rawHost;
        }

        return $canonicalAppHost ?? 'localhost';
    }

    private function resolveCanonicalAppUrlHost(): ?string
    {
        $appUrl = (string) Env::get('APP_URL', '');
        $appUrlHost = parse_url($appUrl, PHP_URL_HOST);
        if (!is_string($appUrlHost) || $appUrlHost === '') {
            return null;
        }

        $appUrlPort = parse_url($appUrl, PHP_URL_PORT);
        return $appUrlPort !== null ? "{$appUrlHost}:{$appUrlPort}" : $appUrlHost;
    }

    private static function stripPort(string $host): string
    {
        if (str_starts_with($host, '[')) {
            $closing = strpos($host, ']');
            return $closing !== false ? substr($host, 0, $closing + 1) : $host;
        }

        return explode(':', $host, 2)[0];
    }

    public function uri(): string
    {
        $raw = (string) (
            $this->server('REQUEST_URI')
            ?? $this->server('HTTP_X_ORIGINAL_URL')
            ?? $this->server('UNENCODED_URL')
            ?? '/'
        );
        $clean = str_replace(["\r", "\n", "\0"], '', $raw);
        return $clean !== '' && str_starts_with($clean, '/') ? $clean : '/' . ltrim($clean, '/');
    }
}