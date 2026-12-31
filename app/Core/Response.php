<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function sendSecurityHeaders(): void
    {
        if (!headers_sent()) {
            header('X-Frame-Options: DENY');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
            header('Cross-Origin-Opener-Policy: same-origin');
            header('Cross-Origin-Resource-Policy: same-origin');
            header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');
        }
    }

    /** @var (\Closure(string, int): never)|null */
    public static ?\Closure $htmlHandler = null;

    public static function html(string $content, int $statusCode = 200): never
    {
        if (self::$htmlHandler !== null) {
            (self::$htmlHandler)($content, $statusCode);
        }

        self::sendSecurityHeaders();
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        if (!headers_sent()) {
            header('Content-Language: ' . LocaleContext::current());
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
        }
        echo $content;
        exit;
    }

    /** @var (\Closure(string, int, int): never)|null */
    public static ?\Closure $javascriptHandler = null;

    /**
     * Liefert ein CSP-konformes JavaScript-ES6-Modul (z. B. `/i18n/{locale}.js`, F-074).
     */
    public static function javascript(string $content, int $statusCode = 200, int $maxAgeSeconds = 0): never
    {
        if (self::$javascriptHandler !== null) {
            (self::$javascriptHandler)($content, $statusCode, $maxAgeSeconds);
        }

        self::sendSecurityHeaders();
        http_response_code($statusCode);
        header('Content-Type: application/javascript; charset=utf-8');
        if (!headers_sent()) {
            if ($maxAgeSeconds > 0) {
                header('Cache-Control: public, max-age=' . $maxAgeSeconds . ', immutable');
            } else {
                header('Cache-Control: no-store, no-cache, must-revalidate, private');
            }
        }
        echo $content;
        exit;
    }

    /** @var (\Closure(string, int, int): never)|null */
    public static ?\Closure $cssHandler = null;

    /**
     * Liefert ein CSP-konformes Stylesheet aus dem Laufzeit-Speicher (z. B. `/appearance/custom-scheme.css`, F-062).
     */
    public static function css(string $content, int $statusCode = 200, int $maxAgeSeconds = 0): never
    {
        if (self::$cssHandler !== null) {
            (self::$cssHandler)($content, $statusCode, $maxAgeSeconds);
        }

        self::sendSecurityHeaders();
        http_response_code($statusCode);
        header('Content-Type: text/css; charset=utf-8');
        if (!headers_sent()) {
            if ($maxAgeSeconds >= 86400) {
                header('Cache-Control: public, max-age=' . $maxAgeSeconds . ', immutable');
            } elseif ($maxAgeSeconds > 0) {
                header('Cache-Control: public, max-age=' . $maxAgeSeconds);
            } else {
                header('Cache-Control: no-store, no-cache, must-revalidate, private');
            }
        }
        echo $content;
        exit;
    }

    /** @var (\Closure(string, string, int, bool): never)|null */
    public static ?\Closure $inlineAssetHandler = null;

    /**
     * Liefert ein verifiziertes lokales Branding-Asset (PNG, WebP, ICO, sanitisiertes SVG) aus storage/ aus (F-116).
     * SVG-Dateien erhalten zwingend `Content-Security-Policy: sandbox`.
     */
    public static function inlineAsset(string $filePath, string $mimeType, int $maxAgeSeconds = 300, bool $sandboxCsp = false): never
    {
        if (self::$inlineAssetHandler !== null) {
            (self::$inlineAssetHandler)($filePath, $mimeType, $maxAgeSeconds, $sandboxCsp);
        }

        $cleanMime = trim(str_replace(["\r", "\n", "\0"], '', $mimeType));
        if (!preg_match('/^[a-zA-Z0-9.+-]+\/[a-zA-Z0-9.+-]+$/', $cleanMime)) {
            $cleanMime = 'application/octet-stream';
        }

        self::sendSecurityHeaders();
        http_response_code(200);
        if ($sandboxCsp) {
            header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
        }
        header('Content-Type: ' . $cleanMime);
        header('X-Content-Type-Options: nosniff');
        header('Cross-Origin-Resource-Policy: same-origin');
        $size = @filesize($filePath);
        if ($size !== false) {
            header('Content-Length: ' . $size);
        }
        if (!headers_sent()) {
            if ($maxAgeSeconds >= 86400) {
                header('Cache-Control: public, max-age=' . $maxAgeSeconds . ', immutable');
            } elseif ($maxAgeSeconds > 0) {
                header('Cache-Control: public, max-age=' . $maxAgeSeconds);
            } else {
                header('Cache-Control: no-store, no-cache, must-revalidate, private');
            }
        }

        readfile($filePath);
        exit;
    }

    /** @var (\Closure(string, string, string): never)|null */
    public static ?\Closure $downloadContentHandler = null;

    /**
     * Liefert generierte Text-/JSON-Inhalte als sicheren Datei-Download aus (z. B. Corporate-Design-JSON-Export, F-116).
     */
    public static function downloadContent(string $content, string $filename, string $mimeType = 'application/json; charset=utf-8'): never
    {
        if (self::$downloadContentHandler !== null) {
            (self::$downloadContentHandler)($content, $filename, $mimeType);
        }

        $cleanName = str_replace(["\r", "\n", "\0", '"', '\\', '/'], '_', basename($filename));
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $cleanName) ?: 'export.json';
        $cleanMime = trim(str_replace(["\r", "\n", "\0"], '', $mimeType));

        self::sendSecurityHeaders();
        http_response_code(200);
        header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
        header('Content-Type: ' . $cleanMime);
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-transform, no-store, must-revalidate');

        echo $content;
        exit;
    }

    /** @var (\Closure(array, int, array): never)|null */
    public static ?\Closure $scimHandler = null;

    /**
     * Standardisiertes SCIM 2.0 Response-Format (RFC 7644).
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public static function scim(array $data, int $statusCode = 200, array $headers = []): never
    {
        if (self::$scimHandler !== null) {
            (self::$scimHandler)($data, $statusCode, $headers);
        }

        self::sendSecurityHeaders();
        http_response_code($statusCode);
        header('Content-Type: application/scim+json; charset=utf-8');
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }
        foreach ($headers as $name => $value) {
            $safeName = str_replace(["\r", "\n", "\0", ':'], '', (string) $name);
            $safeValue = str_replace(["\r", "\n", "\0"], '', (string) $value);
            if ($safeName !== '') {
                header($safeName . ': ' . $safeValue);
            }
        }
        echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function noContent(): never
    {
        if (self::$scimHandler !== null) {
            (self::$scimHandler)([], 204, []);
        }

        self::sendSecurityHeaders();
        http_response_code(204);
        exit;
    }

    /** @var (\Closure(array, int): never)|null */
    public static ?\Closure $jsonHandler = null;

    public static function json(array $data, int $statusCode = 200): never
    {
        if (self::$jsonHandler !== null) {
            (self::$jsonHandler)($data, $statusCode);
        }

        self::sendSecurityHeaders();
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }
        echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Einheitliches JSON-Envelope-Format gemäß Architekturregel 4.
     *
     * @param array<string, mixed> $data
     */
    public static function jsonSuccess(array $data = [], int $statusCode = 200): never
    {
        self::json([
            'success' => true,
            'data'    => $data,
            'error'   => null,
        ], $statusCode);
    }

    /**
     * Einheitliches JSON-Envelope-Fehlerformat gemäß Architekturregel 4.
     *
     * @param array<string, mixed> $details
     */
    public static function jsonError(string $message, int $statusCode = 400, array $details = []): never
    {
        self::json([
            'success' => false,
            'data'    => null,
            'error'   => [
                'code'    => $statusCode,
                'message' => $message,
                'details' => $details,
            ],
        ], $statusCode);
    }

    /**
     * Sicherer Datei-Download mit Content-Disposition: attachment und X-Content-Type-Options: nosniff (Architekturregel 8).
     */
    public static function download(string $filePath, string $originalFilename, string $mimeType, int $sizeBytes): never
    {
        $cleanOriginal = str_replace(["\r", "\n", "\0", '"', '\\', '/'], '_', basename($originalFilename));
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $cleanOriginal) ?: 'attachment.bin';
        $cleanMime = trim(str_replace(["\r", "\n", "\0"], '', $mimeType));
        if (!preg_match('/^[a-zA-Z0-9.+-]+\/[a-zA-Z0-9.+-]+$/', $cleanMime)) {
            $cleanMime = 'application/octet-stream';
        }

        self::sendSecurityHeaders();
        http_response_code(200);
        header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
        header('Content-Type: ' . $cleanMime);
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . $sizeBytes);
        header('Cache-Control: private, no-transform, no-store, must-revalidate');

        readfile($filePath);
        exit;
    }

    /** @var (\Closure(string, int): never)|null */
    public static ?\Closure $redirectHandler = null;

    public static function redirect(string $url, int $statusCode = 302): never
    {
        $safeUrl = str_replace(["\r", "\n", "\0"], '', trim($url));
        if ($safeUrl === '') {
            $safeUrl = '/';
        }

        if (self::$redirectHandler !== null) {
            (self::$redirectHandler)($safeUrl, $statusCode);
        }

        http_response_code($statusCode);
        self::sendSecurityHeaders();
        header("Location: {$safeUrl}");
        exit;
    }

    /**
     * Liefert statuscode-spezifische lokalisierte Metadaten für Fehler-Modal & Fehler-Karte (F-066, F-074).
     *
     * @return array{title: string, badge: string, icon: string, severity: string}
     */
    public static function resolveErrorMeta(int $statusCode): array
    {
        $translate = static function (string $key, string $fallback): string {
            $value = Translator::trans($key);
            return $value === $key ? $fallback : $value;
        };

        return match ($statusCode) {
            401 => [
                'title'    => $translate('errors.http.401_title', 'Sitzung abgelaufen'),
                'badge'    => 'HTTP 401',
                'icon'     => 'lock',
                'severity' => 'warning',
            ],
            403 => [
                'title'    => $translate('errors.http.403_title', 'Zugriff verweigert'),
                'badge'    => 'HTTP 403',
                'icon'     => 'shield',
                'severity' => 'danger',
            ],
            404 => [
                'title'    => $translate('errors.http.404_title', 'Seite nicht gefunden'),
                'badge'    => 'HTTP 404',
                'icon'     => 'search',
                'severity' => 'warning',
            ],
            419 => [
                'title'    => $translate('errors.http.419_title', 'Sitzung oder Formular abgelaufen'),
                'badge'    => 'HTTP 419',
                'icon'     => 'warning',
                'severity' => 'warning',
            ],
            500 => [
                'title'    => $translate('errors.http.500_title', 'Systemfehler aufgetreten'),
                'badge'    => 'HTTP 500',
                'icon'     => 'alert-triangle',
                'severity' => 'danger',
            ],
            default => [
                'title'    => $statusCode >= 500
                    ? $translate('errors.http.500_title', 'Systemfehler aufgetreten')
                    : $translate('errors.http.generic_title', 'Fehler aufgetreten'),
                'badge'    => "HTTP {$statusCode}",
                'icon'     => $statusCode >= 500 ? 'alert-triangle' : 'warning',
                'severity' => $statusCode >= 500 ? 'danger' : 'warning',
            ],
        };
    }

    /**
     * Extrahiert einen sicheren, anwendungs-internen relativen Pfad aus dem HTTP-Referer (CWE-601 & Loop-Schutz, F-066).
     */
    public static function resolveSafeInternalReferer(Request $request): ?string
    {
        $rawReferer = $request->header('Referer');
        if ($rawReferer === null) {
            return null;
        }

        $rawReferer = trim($rawReferer);
        if ($rawReferer === '' || strpbrk($rawReferer, "\r\n\0") !== false) {
            return null;
        }

        $parts = parse_url($rawReferer);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $refHost = strtolower((string) $parts['host']);
        $refPort = isset($parts['port']) ? (int) $parts['port'] : null;
        if (($scheme === 'http' && $refPort === 80) || ($scheme === 'https' && $refPort === 443)) {
            $refPort = null;
        }
        $normalizedRefHost = $refPort !== null ? "{$refHost}:{$refPort}" : $refHost;

        $reqHostRaw = strtolower($request->host());
        $reqHostParts = parse_url($request->scheme() . '://' . $reqHostRaw);
        $reqHost = strtolower((string) ($reqHostParts['host'] ?? $reqHostRaw));
        $reqPort = isset($reqHostParts['port']) ? (int) $reqHostParts['port'] : null;
        if (($request->scheme() === 'http' && $reqPort === 80) || ($request->scheme() === 'https' && $reqPort === 443)) {
            $reqPort = null;
        }
        $normalizedReqHost = $reqPort !== null ? "{$reqHost}:{$reqPort}" : $reqHost;

        if ($normalizedRefHost !== $normalizedReqHost) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }
        $relative = $path . (isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '');

        if (!\App\Middleware\AuthMiddleware::isSafeRedirectUrl($relative)) {
            return null;
        }

        // Loop-Schutz: Bei GET-Aufrufen nicht auf exakt dieselbe URL zurückleiten (z. B. nach Reload einer 403/404-Seite)
        if ($request->method() === 'GET') {
            $normRef = rtrim($relative, '/') ?: '/';
            $normCur = rtrim($request->uri(), '/') ?: '/';
            if ($normRef === $normCur) {
                return null;
            }
        }

        return $relative;
    }

    public static function abort(Request $request, int $statusCode, string $message, ?string $errorReferenceId = null): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if ($request->wantsJson()) {
            $errorPayload = [
                'code'    => $statusCode,
                'message' => $message,
            ];
            if ($errorReferenceId !== null && $errorReferenceId !== '') {
                $errorPayload['reference_id'] = $errorReferenceId;
            }
            self::json([
                'success' => false,
                'data'    => null,
                'error'   => $errorPayload,
            ], $statusCode);
        }

        $meta = self::resolveErrorMeta($statusCode);

        // Hybrides Fehler-Modal (F-066): Bei interner Browser-Navigation (außer 401/500) zurück zur Ursprungsseite + Modal
        $canUseSession = session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli';
        if ($statusCode !== 500 && $statusCode !== 401 && $canUseSession) {
            $safeReferer = self::resolveSafeInternalReferer($request);
            if ($safeReferer !== null) {
                Session::flashErrorModal($statusCode, $meta['title'], $message, $meta['severity']);
                self::redirect($safeReferer, 302);
            }
        }

        // Direktaufruf, 401 oder HTTP 500: Zentrierte Fehler-Karte im normalen Layout
        $isLoggedIn = Session::has('user_id');
        $layout = $isLoggedIn ? 'layouts/app' : 'layouts/guest';
        $brandAppName = \App\Services\BrandingService::resolveCurrentAppName();
        $canSearchSystemLogs = $statusCode === 500
            && $isLoggedIn
            && !DemoMode::isEnabled()
            && Session::hasPermission('system.logs.view');

        try {
            View::render('errors/http_error', [
                'pageTitle'           => $meta['title'] . ' – ' . $brandAppName,
                'statusCode'          => $statusCode,
                'errorTitle'          => $meta['title'],
                'errorBadge'          => $meta['badge'],
                'errorIcon'           => $meta['icon'],
                'errorSeverity'       => $meta['severity'],
                'errorMessage'        => $message,
                'isLoggedIn'          => $isLoggedIn,
                'errorReferenceId'    => $errorReferenceId,
                'canSearchSystemLogs' => $canSearchSystemLogs,
            ], $layout, $statusCode);
        } catch (\Throwable $e) {
            // Test-Handler-Exceptions (die exit() in Unit-Tests abfangen) niemals verschlucken
            if (self::$htmlHandler !== null) {
                throw $e;
            }
        }

        // Fail-Safe-Notfallseite, falls das Layout-Rendering selbst (z. B. bei kritischem 500er) fehlschlägt
        $safeLocale = htmlspecialchars(LocaleContext::current(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeTitle = htmlspecialchars($meta['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeBrandName = htmlspecialchars($brandAppName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeBadge = htmlspecialchars($meta['badge'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeMsg = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeRefHtml = ($errorReferenceId !== null && $errorReferenceId !== '')
            ? '<p class="ref">Referenz-ID: <code>' . htmlspecialchars($errorReferenceId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></p>'
            : '';
        $backHomeRaw = Translator::trans('errors.back_to_home');
        $safeBackHome = htmlspecialchars($backHomeRaw === 'errors.back_to_home' ? 'Zur Startseite' : $backHomeRaw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $accentColor = $meta['severity'] === 'danger' ? '#ef4444' : '#f59e0b';
        self::html(
            "<!DOCTYPE html><html lang='{$safeLocale}'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1.0'>"
            . "<title>{$safeTitle} – {$safeBrandName}</title>"
            . "<style>:root{color-scheme:light dark}body{font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#1e293b;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:1.5rem;box-sizing:border-box}"
            . ".box{background:#fff;padding:2rem;border-radius:10px;box-shadow:0 12px 32px rgba(15,23,42,.12);max-width:480px;width:100%;border-top:4px solid {$accentColor}}"
            . ".badge{display:inline-block;font-size:.75rem;font-weight:600;padding:.2rem .55rem;border-radius:999px;background:#f1f5f9;color:#475569;margin-bottom:.75rem}"
            . "h1{margin:0 0 .5rem 0;font-size:1.25rem}p{margin:0 0 1.25rem 0;line-height:1.5;color:#475569}.ref{font-size:.85rem}code{background:#f1f5f9;padding:.15rem .4rem;border-radius:4px}"
            . "a{display:inline-block;background:#2563eb;color:#fff;text-decoration:none;padding:.55rem 1rem;border-radius:6px;font-weight:500;font-size:.9rem}"
            . "@media(prefers-color-scheme:dark){body{background:#0f172a;color:#e2e8f0}.box{background:#1e293b;box-shadow:0 12px 32px rgba(0,0,0,.45)}.badge,code{background:#334155;color:#cbd5e1}p{color:#94a3b8}}</style></head>"
            . "<body><div class='box'><span class='badge'>{$safeBadge}</span><h1>{$safeTitle}</h1><p>{$safeMsg}</p>{$safeRefHtml}<a href='/'>{$safeBackHome}</a></div></body></html>",
            $statusCode
        );
    }
}