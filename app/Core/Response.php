<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function sendSecurityHeaders(): void
    {
        if (!headers_sent()) {
            header('X-Frame-Options: SAMEORIGIN');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: strict-origin-when-cross-origin');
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
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
        }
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
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($originalFilename)) ?: 'attachment.bin';
        $cleanMime = trim(str_replace(["\r", "\n", "\0"], '', $mimeType));
        if (!preg_match('/^[a-zA-Z0-9.+-]+\/[a-zA-Z0-9.+-]+$/', $cleanMime)) {
            $cleanMime = 'application/octet-stream';
        }

        http_response_code(200);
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
        header("Location: {$safeUrl}");
        exit;
    }

    public static function abort(Request $request, int $statusCode, string $message): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if ($request->wantsJson()) {
            self::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => $statusCode,
                    'message' => $message,
                ],
            ], $statusCode);
        }

        $safeMsg = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        self::html("<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'><title>Fehler {$statusCode}</title>
            <style>body{font-family:system-ui,sans-serif;background:#f8fafc;color:#1e293b;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
            .box{background:#fff;padding:2rem;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,.08);max-width:480px;border-left:4px solid #ef4444}
            h1{margin-top:0;font-size:1.25rem;color:#b91c1c}a{color:#2563eb;text-decoration:none}</style></head>
            <body><div class='box'><h1>HTTP {$statusCode} – Zugriff verweigert / Fehler</h1><p>{$safeMsg}</p><p><a href='/'>&larr; Zurück zur Startseite</a></p></div></body></html>",
            $statusCode
        );
    }
}