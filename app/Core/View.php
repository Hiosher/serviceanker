<?php
declare(strict_types=1);

namespace App\Core {

use RuntimeException;

final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): void
    {
        $basePath = dirname(__DIR__, 2) . '/views/';
        $viewFile = $basePath . ltrim($template, '/') . '.php';

        if (!is_file($viewFile)) {
            throw new RuntimeException("View-Template nicht gefunden: {$template}");
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        if ($layout !== null) {
            $layoutFile = $basePath . ltrim($layout, '/') . '.php';
            if (!is_file($layoutFile)) {
                throw new RuntimeException("Layout-Template nicht gefunden: {$layout}");
            }
            ob_start();
            require $layoutFile;
            $finalHtml = (string) ob_get_clean();
            Response::html($finalHtml);
        }

        Response::html($content);
    }

    /**
     * XSS-sicheres Escaping für Ausgaben in Views (Architekturregel 8)
     */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Formatiert einen UTC-DateTimeImmutable-Zeitstempel in die lokale Anzeige-Zeitzone (Architekturregel 6)
     */
    public static function formatLocal(\DateTimeImmutable $utcDate, string $format = 'd.m.Y H:i:s'): string
    {
        $tzName = (string) Env::get('APP_DISPLAY_TIMEZONE', 'Europe/Berlin');
        return $utcDate->setTimezone(new \DateTimeZone($tzName))->format($format);
    }
}
}

namespace {
    if (!function_exists('e')) {
        function e(mixed $value): string
        {
            return \App\Core\View::e($value);
        }
    }
}