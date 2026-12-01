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

        if (
            in_array($str[0], self::FORMULA_PREFIX_CHARS, true)
            || preg_match('/^[\p{Z}\p{C}\s]*[=+\-@\t\r\n]/u', $str) === 1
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
