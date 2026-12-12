<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use RuntimeException;

/**
 * Robuster CSV-Datei-Parser für das universelle Datentransfer-Center (F-019).
 *
 * Entfernt automatisch ein eventuell vorhandenes UTF-8 BOM (`\xEF\xBB\xBF`), ermittelt
 * das verwendete Spaltentrennzeichen (`,`, `;`, `\t`, `|`) heuristisch anhand der Kopfzeile
 * und überspringt leere Zeilen.
 */
class CsvParser
{
    public const MAX_FILE_BYTES = 10 * 1024 * 1024; // 10 MB
    public const MAX_ROWS = 50000;

    /**
     * @return array{headers: list<string>, rows: list<array<string, string>>}
     */
    public function parseFile(string $filePath): array
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new RuntimeException("CSV-Datei nicht lesbar: {$filePath}");
        }

        // Größenlimit vor dem Einlesen gegen Memory-/DoS-Exhaustion (LOW-05)
        $fileBytes = @filesize($filePath);
        if ($fileBytes !== false && $fileBytes > self::MAX_FILE_BYTES) {
            throw new RuntimeException('CSV-Datei überschreitet das zulässige Größenlimit von 10 MB.');
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Konnte CSV-Datei nicht öffnen: {$filePath}");
        }

        // 1. Trennzeichen erkennen & BOM überspringen
        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            return ['headers' => [], 'rows' => []];
        }

        // UTF-8 BOM entfernen
        $bom = pack('H*', 'EFBBBF');
        if (str_starts_with($firstLine, $bom)) {
            $firstLine = substr($firstLine, 3);
        }

        $delimiter = $this->detectDelimiter($firstLine);

        // Dateizeiger zurücksetzen und BOM überspringen
        rewind($handle);
        $headerCheck = fread($handle, 3);
        if ($headerCheck !== $bom) {
            rewind($handle);
        }

        // 2. Kopfzeile einlesen
        $rawHeaders = fgetcsv($handle, 0, $delimiter, '"', '');
        if ($rawHeaders === false || empty($rawHeaders)) {
            fclose($handle);
            return ['headers' => [], 'rows' => []];
        }

        $headers = [];
        foreach ($rawHeaders as $idx => $header) {
            $cleaned = trim((string) $header);
            // Zusätzlicher Schutz vor Rest-BOM
            $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', $cleaned) ?? $cleaned;
            $headers[] = $cleaned !== '' ? $cleaned : "column_" . ($idx + 1);
        }

        // 3. Zeilen einlesen
        $rows = [];
        $headerCount = count($headers);

        while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            // Leerzeilen ignorieren
            if (count($data) === 1 && ($data[0] === null || trim((string) $data[0]) === '')) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);
                throw new RuntimeException('CSV-Datei überschreitet das zulässige Limit von ' . self::MAX_ROWS . ' Datenzeilen.');
            }

            $row = [];
            foreach ($headers as $index => $header) {
                $val = $data[$index] ?? '';
                $row[$header] = is_string($val) ? trim($val) : (string) $val;
            }
            $rows[] = $row;
        }

        fclose($handle);

        return [
            'headers' => $headers,
            'rows'    => $rows,
        ];
    }

    private function detectDelimiter(string $sample): string
    {
        $delimiters = [',', ';', "\t", '|'];
        $counts = [];

        foreach ($delimiters as $delim) {
            $counts[$delim] = substr_count($sample, $delim);
        }

        arsort($counts);
        $best = key($counts);

        return ($counts[$best] > 0) ? $best : ';';
    }
}
