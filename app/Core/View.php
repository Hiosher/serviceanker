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
        if (is_array($value)) {
            $flat = array_map(
                static fn(mixed $item): string => is_scalar($item) || $item === null
                    ? (string) $item
                    : (string) json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $value
            );
            $str = implode(', ', $flat);
        } elseif (is_bool($value)) {
            $str = $value ? '1' : '';
        } elseif (is_scalar($value) || $value === null || (is_object($value) && method_exists($value, '__toString'))) {
            $str = (string) $value;
        } else {
            $str = (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Formatiert einen UTC-DateTimeImmutable-Zeitstempel in die lokale Anzeige-Zeitzone (Architekturregel 6)
     */
    public static function formatLocal(?\DateTimeImmutable $utcDate, string $format = 'd.m.Y H:i:s', string $default = ''): string
    {
        if ($utcDate === null) {
            return $default;
        }

        $tzName = (string) Env::get('APP_DISPLAY_TIMEZONE', 'Europe/Berlin');
        return $utcDate->setTimezone(new \DateTimeZone($tzName))->format($format);
    }

    /**
     * Rendert ein sicheres Inline-SVG-Icon (Architekturregel 10)
     *
     * @param array<string, string|int> $attributes
     */
    public static function svgIcon(string $name, array $attributes = []): string
    {
        return IconHelper::render($name, $attributes);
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

    if (!function_exists('format_local')) {
        /**
         * Formatiert einen UTC-DateTimeImmutable-Zeitstempel in die lokale Anzeige-Zeitzone (Architekturregel 6)
         */
        function format_local(?\DateTimeImmutable $utcDate, string $format = 'd.m.Y H:i:s', string $default = ''): string
        {
            return \App\Core\View::formatLocal($utcDate, $format, $default);
        }
    }

    if (!function_exists('svg_icon')) {
        /**
         * @param array<string, string|int> $attributes
         */
        function svg_icon(string $name, array $attributes = []): string
        {
            return \App\Core\View::svgIcon($name, $attributes);
        }
    }

    if (!function_exists('icon')) {
        /**
         * @param array<string, string|int> $attributes
         */
        function icon(string $name, array $attributes = []): string
        {
            return \App\Core\View::svgIcon($name, $attributes);
        }
    }

    if (!function_exists('is_module_enabled')) {
        /**
         * Prüft, ob ein Systemmodul aktiv ist (mit sicherem Fallback für Views ohne DB)
         */
        function is_module_enabled(\App\Enums\SystemModule|string $module): bool
        {
            try {
                $service = new \App\Services\ModuleManagementService();
                return $service->isEnabled($module);
            } catch (\Throwable) {
                return true;
            }
        }
    }

    if (!function_exists('is_dashboard_widget_visible')) {
        /**
         * Prüft, ob ein Dashboard-Widget sichtbar ist (eingeschaltet und abhängiges Modul aktiv).
         */
        function is_dashboard_widget_visible(string $widgetKey): bool
        {
            try {
                $service = new \App\Services\ModuleManagementService();
                return $service->isDashboardWidgetVisible($widgetKey);
            } catch (\Throwable) {
                return true;
            }
        }
    }
}
