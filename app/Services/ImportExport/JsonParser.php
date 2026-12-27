<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use RuntimeException;

/**
 * JSON-Datei-Parser für das universelle Datentransfer-Center (F-019).
 *
 * Unterstützt sowohl direkte JSON-Objektlisten (`[ {...}, {...} ]`) als auch
 * gekapselte Strukturen (`{ "data": [ {...} ] }`) und bereinigt ein eventuelles UTF-8 BOM.
 */
final class JsonParser
{
    public const MAX_FILE_BYTES = 10_485_760; // 10 MB (SA-M18)
    public const MAX_JSON_DEPTH = 16;
    public const MAX_ROWS       = 25_000;

    /**
     * @return array{headers: list<string>, rows: list<array<string, mixed>>}
     */
    public function parseFile(string $filePath): array
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new RuntimeException("JSON-Datei nicht lesbar: {$filePath}");
        }

        $fileSize = @filesize($filePath);
        if ($fileSize === false || $fileSize <= 0 || $fileSize > self::MAX_FILE_BYTES) {
            throw new RuntimeException('JSON-Importdatei ist leer oder überschreitet das Sicherheitslimit von 10 MB.');
        }

        $content = file_get_contents($filePath, false, null, 0, self::MAX_FILE_BYTES + 1);
        if ($content === false || strlen($content) > self::MAX_FILE_BYTES) {
            throw new RuntimeException('JSON-Importdatei konnte nicht gelesen werden oder überschreitet 10 MB.');
        }

        // BOM entfernen
        $content = preg_replace('/^\xEF\xBB\xBF/', '', trim($content)) ?? trim($content);

        $decoded = json_decode($content, true, self::MAX_JSON_DEPTH);
        if (!is_array($decoded)) {
            throw new RuntimeException("Ungültiges JSON-Format, Verschachtelungstiefe überschritten (max. " . self::MAX_JSON_DEPTH . ") oder leere Datei.");
        }

        // Unterstützt [ {...}, {...} ] oder { "data": [ {...}, ... ] }
        $list = $decoded;
        if (isset($decoded['data']) && is_array($decoded['data'])) {
            $list = $decoded['data'];
        }

        if (count($list) > self::MAX_ROWS) {
            throw new RuntimeException('JSON-Importdatei überschreitet das Zeilenlimit von ' . self::MAX_ROWS . ' Datensätzen.');
        }

        $headersMap = [];
        $rows = [];

        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            $cleanRow = [];
            foreach ($item as $k => $v) {
                $strKey = (string) $k;
                $headersMap[$strKey] = true;
                $cleanRow[$strKey] = is_scalar($v) ? (string) $v : $v;
            }
            $rows[] = $cleanRow;
        }

        return [
            'headers' => array_keys($headersMap),
            'rows'    => $rows,
        ];
    }
}
