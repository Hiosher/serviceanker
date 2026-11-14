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
    /**
     * @return array{headers: list<string>, rows: list<array<string, mixed>>}
     */
    public function parseFile(string $filePath): array
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new RuntimeException("JSON-Datei nicht lesbar: {$filePath}");
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            throw new RuntimeException("Konnte JSON-Datei nicht lesen: {$filePath}");
        }

        // BOM entfernen
        $content = preg_replace('/^\xEF\xBB\xBF/', '', trim($content)) ?? trim($content);

        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Ungültiges JSON-Format oder leere Datei.");
        }

        // Unterstützt [ {...}, {...} ] oder { "data": [ {...}, ... ] }
        $list = $decoded;
        if (isset($decoded['data']) && is_array($decoded['data'])) {
            $list = $decoded['data'];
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
