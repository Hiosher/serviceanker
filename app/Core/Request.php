<?php
declare(strict_types=1);

namespace App\Core;

use App\DTOs\UploadedFileDto;

final class Request
{
    private array $jsonPayload = [];
    private array $routeParams = [];

    /**
     * @var array<string, mixed>
     */
    public array $server = [];

    public function __construct()
    {
        $this->server = &$_SERVER;

        $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($contentType, 'application/json') || str_contains($contentType, 'application/scim+json')) {
            $raw = file_get_contents('php://input');
            if ($raw !== false && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $this->jsonPayload = $decoded;
                }
            }
        }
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

    public function ip(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'), 0, 255);
    }

    public function isSecure(): bool
    {
        $https = $this->server('HTTPS');
        if ($https !== null && strtolower((string)$https) !== 'off' && (string)$https !== '') {
            return true;
        }

        $forwardedProto = $this->server('HTTP_X_FORWARDED_PROTO');
        if ($forwardedProto !== null && strtolower((string)$forwardedProto) === 'https') {
            return true;
        }

        $frontEndHttps = $this->server('HTTP_FRONT_END_HTTPS');
        if ($frontEndHttps !== null && strtolower((string)$frontEndHttps) !== 'off') {
            return true;
        }

        $serverPort = $this->server('SERVER_PORT');
        if ($serverPort !== null && (int)$serverPort === 443) {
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
        $host = $this->server('HTTP_HOST') ?? $this->server('SERVER_NAME') ?? 'localhost';
        return (string) $host;
    }

    public function uri(): string
    {
        return (string) (
            $this->server('REQUEST_URI')
            ?? $this->server('HTTP_X_ORIGINAL_URL')
            ?? $this->server('UNENCODED_URL')
            ?? '/'
        );
    }
}