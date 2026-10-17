<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function html(string $content, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        echo $content;
        exit;
    }

    public static function json(array $data, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function redirect(string $url, int $statusCode = 302): never
    {
        http_response_code($statusCode);
        header("Location: {$url}");
        exit;
    }

    public static function abort(Request $request, int $statusCode, string $message): never
    {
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