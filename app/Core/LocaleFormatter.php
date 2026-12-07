<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;
use NumberFormatter;

/**
 * Lokalisierte Datums-, Zeit-, Zahlen- und Währungsformatierung auf Basis von `ext-intl` (F-074).
 *
 * Konventionen:
 * - `de`: DD.MM.YYYY / DD.MM.YYYY HH:mm, Dezimalkomma / Tausenderpunkt (`1.234,56`).
 * - `en`: Internationales 24h-Format YYYY-MM-DD / YYYY-MM-DD HH:mm, Dezimalpunkt / Tausenderkomma (`1,234.56`).
 */
final class LocaleFormatter
{
    public static function formatDate(?DateTimeImmutable $utcDate, string $default = '', ?string $locale = null): string
    {
        if ($utcDate === null) {
            return $default;
        }

        $manifest = LocaleContext::manifest($locale);
        return self::toDisplayTimezone($utcDate)->format($manifest->dateFormat);
    }

    public static function formatDateTime(
        ?DateTimeImmutable $utcDate,
        bool $withSeconds = false,
        string $default = '',
        ?string $locale = null,
    ): string {
        if ($utcDate === null) {
            return $default;
        }

        $manifest = LocaleContext::manifest($locale);
        $pattern  = $withSeconds ? $manifest->datetimeSecondsFormat : $manifest->datetimeFormat;
        return self::toDisplayTimezone($utcDate)->format($pattern);
    }

    public static function formatTime(
        ?DateTimeImmutable $utcDate,
        bool $withSeconds = false,
        string $default = '',
        ?string $locale = null,
    ): string {
        if ($utcDate === null) {
            return $default;
        }

        $manifest = LocaleContext::manifest($locale);
        $pattern  = $withSeconds ? ($manifest->timeFormat . ':s') : $manifest->timeFormat;
        return self::toDisplayTimezone($utcDate)->format($pattern);
    }

    /**
     * Formatiert einen UTC-Zeitstempel in die lokale Anzeige-Zeitzone.
     * Unterstützt sowohl explizite PHP-Formatstrings (abwärtskompatibel) als auch
     * benannte, sprachbewusste Presets (`date`, `datetime`, `datetime_seconds`, `time`).
     */
    public static function formatLocal(
        ?DateTimeImmutable $utcDate,
        ?string $format = null,
        string $default = '',
        ?string $locale = null,
    ): string {
        if ($utcDate === null) {
            return $default;
        }

        $manifest = LocaleContext::manifest($locale);
        $resolvedFormat = match ($format) {
            null, 'datetime_seconds' => $manifest->datetimeSecondsFormat,
            'datetime'               => $manifest->datetimeFormat,
            'date'                   => $manifest->dateFormat,
            'time'                   => $manifest->timeFormat,
            default                  => $format,
        };

        return self::toDisplayTimezone($utcDate)->format($resolvedFormat);
    }

    public static function formatNumber(int|float $value, int $decimals = 0, ?string $locale = null): string
    {
        $manifest = LocaleContext::manifest($locale);
        if (class_exists(NumberFormatter::class)) {
            $formatter = new NumberFormatter($manifest->intlLocale, NumberFormatter::DECIMAL);
            $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
            $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);
            $formatted = $formatter->format($value);
            if (is_string($formatted)) {
                return $formatted;
            }
        }

        $isGerman = str_starts_with($manifest->code, 'de');
        return number_format((float) $value, $decimals, $isGerman ? ',' : '.', $isGerman ? '.' : ',');
    }

    public static function formatCurrency(int|float $value, string $currency = 'EUR', ?string $locale = null): string
    {
        $manifest     = LocaleContext::manifest($locale);
        $currencyCode = strtoupper(trim($currency)) ?: 'EUR';

        if (class_exists(NumberFormatter::class)) {
            $formatter = new NumberFormatter($manifest->intlLocale, NumberFormatter::CURRENCY);
            $formatted = $formatter->formatCurrency((float) $value, $currencyCode);
            if (is_string($formatted)) {
                return $formatted;
            }
        }

        $number = self::formatNumber($value, 2, $locale);
        return $currencyCode === 'EUR' ? ($number . ' €') : ($number . ' ' . $currencyCode);
    }

    private static function toDisplayTimezone(DateTimeImmutable $utcDate): DateTimeImmutable
    {
        $tzName = (string) Env::get('APP_DISPLAY_TIMEZONE', 'Europe/Berlin');
        return $utcDate->setTimezone(new DateTimeZone($tzName));
    }
}
