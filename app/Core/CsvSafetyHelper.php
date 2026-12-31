<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Schutz vor CSV Formula Injection (CWE-1236 / OWASP) für alle CSV-Exporte.
 */
final class CsvSafetyHelper
{
    private const FORMULA_PREFIX_CHARS = ['=', '+', '-', '@', "\t", "\r", "\n"];

    public static function sanitizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_array($value) || is_object($value)) {
            $str = (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } else {
            $str = (string) $value;
        }

        if ($str === '') {
            return '';
        }

        // NUL-Bytes entfernen (verhindert Parser-/Präfix-Bypasses)
        $str = str_replace("\0", '', $str);
        if ($str === '') {
            return '';
        }

        // Ungültige UTF-8-Bytefolgen bereinigen, damit der PCRE-/u-Matcher nicht mit `false` fail-open schlägt (SA-AUD-H06)
        $isValidUtf8 = function_exists('mb_check_encoding')
            ? mb_check_encoding($str, 'UTF-8')
            : preg_match('//u', $str) === 1;
        if (!$isValidUtf8) {
            $scrubbed = false;
            if (function_exists('iconv')) {
                $scrubbed = @iconv('UTF-8', 'UTF-8//IGNORE', $str);
            }
            if (is_string($scrubbed)) {
                $str = $scrubbed;
            } elseif (function_exists('mb_scrub')) {
                $str = mb_scrub($str, 'UTF-8');
            } else {
                $str = preg_replace('/[\x80-\xFF]/', '', $str) ?? '';
            }
            if ($str === '') {
                return '';
            }
        }

        // Fail-Closed-Prüfung (ASCII + Unicode inkl. PCRE-Fehler !== 0)
        if (
            in_array($str[0], self::FORMULA_PREFIX_CHARS, true)
            || preg_match('/^[\x00-\x20\x7F]*[=+\-@\t\r\n]/', $str) !== 0
            || preg_match('/^[\p{Z}\p{C}\s]*[=+\-@\t\r\n]/u', $str) !== 0
        ) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * @param array<int|string, mixed> $row
     * @return array<int|string, string>
     */
    public static function sanitizeRow(array $row): array
    {
        $result = [];
        foreach ($row as $key => $value) {
            $result[$key] = self::sanitizeCell($value);
        }
        return $result;
    }
}
