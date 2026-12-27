<?php
declare(strict_types=1);

namespace App\Services;

use ZipArchive;

/**
 * Lokaler Zero-Dependency Dokumenten-Textextraktor für Herstellerunterlagen
 * (Produktblätter, Angebote, TOMs, AVV, Sicherheitszertifikate).
 */
class ProcurementDocumentExtractorService
{
    private const MAX_EXTRACTED_CHARS = 60000;

    /**
     * Extrahiert durchsuchbaren Klartext aus einer Datei ohne externe Cloud- oder Shell-Abhängigkeiten.
     *
     * @return array{text: string, status: string}
     */
    public function extractFromFile(string $filePath, string $mimeType = '', string $originalFilename = ''): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return ['text' => '', 'status' => 'failed'];
        }

        $ext = strtolower(pathinfo($originalFilename !== '' ? $originalFilename : $filePath, PATHINFO_EXTENSION));
        // Maximale Einlesegröße auf 10 MB begrenzen (DoS-/OOM-Schutz)
        $raw = (string) @file_get_contents($filePath, false, null, 0, 10 * 1024 * 1024);
        if ($raw === '') {
            return ['text' => '', 'status' => 'failed'];
        }

        // 1. Reine Textformate (.txt, .md, .csv, .json, .yml, .log)
        if (in_array($ext, ['txt', 'md', 'markdown', 'csv', 'json', 'yaml', 'yml', 'ini', 'conf'], true)
            || str_starts_with($mimeType, 'text/plain')
            || str_starts_with($mimeType, 'text/markdown')
            || str_starts_with($mimeType, 'text/csv')
            || $mimeType === 'application/json'
        ) {
            return [
                'text'   => $this->normalizeText($raw),
                'status' => 'extracted',
            ];
        }

        // 2. HTML / XML
        if (in_array($ext, ['html', 'htm', 'xml'], true) || str_contains($mimeType, 'html') || str_contains($mimeType, 'xml')) {
            $stripped = strip_tags(preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $raw) ?? $raw);
            $decoded  = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return [
                'text'   => $this->normalizeText($decoded),
                'status' => 'extracted',
            ];
        }

        // 3. Microsoft Word (.docx) oder OpenDocument (.odt) via ZipArchive (inkl. ZIP-Bomb-Größenlimit 5 MB)
        if (in_array($ext, ['docx', 'odt'], true) && class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) === true) {
                $xmlEntry = $ext === 'docx' ? 'word/document.xml' : 'content.xml';
                $xmlContent = $zip->getFromName($xmlEntry, 5 * 1024 * 1024);
                $zip->close();
                if (is_string($xmlContent) && $xmlContent !== '') {
                    $withBreaks = str_replace(['</w:p>', '</text:p>', '<w:br/>', '<w:tab/>'], ["\n", "\n", "\n", "\t"], $xmlContent);
                    $plain = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_XML1, 'UTF-8');
                    $normalized = $this->normalizeText($plain);
                    if ($normalized !== '') {
                        return ['text' => $normalized, 'status' => 'extracted'];
                    }
                }
            }
        }

        // 4. PDF-Dokumente (Native Stream- & Text-Operator-Extraktion)
        if ($ext === 'pdf' || $mimeType === 'application/pdf' || str_starts_with($raw, '%PDF-')) {
            $pdfText = $this->extractFromPdfBytes($raw);
            if ($pdfText !== '') {
                return ['text' => $pdfText, 'status' => 'extracted'];
            }
            return ['text' => '', 'status' => 'unsupported'];
        }

        // Fallback: Prüfen ob Datei weitgehend druckbaren UTF-8/ASCII-Text enthält
        if (preg_match('//u', $raw) === 1) {
            $printableRatio = strlen(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $raw) ?? '') / max(1, strlen($raw));
            if ($printableRatio > 0.85) {
                return ['text' => $this->normalizeText($raw), 'status' => 'extracted'];
            }
        }

        return ['text' => '', 'status' => 'unsupported'];
    }

    /**
     * Extrahiert Text aus PDF-Content-Streams (inkl. FlateDecode-Kompression mit kumulativem Dekompressionsbudget, SA-M18).
     */
    public function extractFromPdfBytes(string $pdfBytes): string
    {
        $chunks = [];
        $maxStreams = 100;
        $maxTotalDecompressedBytes = 10 * 1024 * 1024; // 10 MB kumulatives Gesamtbudget
        $maxSingleStreamBytes = 2 * 1024 * 1024;       // 2 MB pro Einzelstream
        $decompressedTotal = 0;
        $processedStreams = 0;

        // Extrahiere alle stream ... endstream Blöcke
        if (preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $pdfBytes, $matches)) {
            foreach ($matches[1] as $streamData) {
                if ($processedStreams >= $maxStreams || $decompressedTotal >= $maxTotalDecompressedBytes) {
                    break;
                }
                $processedStreams++;
                $remainingBudget = min($maxSingleStreamBytes, $maxTotalDecompressedBytes - $decompressedTotal);
                if ($remainingBudget <= 0) {
                    break;
                }

                $decoded = $streamData;
                if (function_exists('gzuncompress')) {
                    $inflated = @gzuncompress($streamData, $remainingBudget);
                    if (is_string($inflated) && $inflated !== '') {
                        $decoded = $inflated;
                        $decompressedTotal += strlen($inflated);
                    } else {
                        $inflatedRaw = @gzinflate($streamData, $remainingBudget);
                        if (is_string($inflatedRaw) && $inflatedRaw !== '') {
                            $decoded = $inflatedRaw;
                            $decompressedTotal += strlen($inflatedRaw);
                        } else {
                            $decompressedTotal += strlen($streamData);
                        }
                    }
                } else {
                    $decompressedTotal += strlen($streamData);
                }

                // Suche nach PDF Text-Operatoren (...) Tj und [...] TJ
                if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)\s*Tj/s', $decoded, $tjMatches)) {
                    foreach ($tjMatches[0] as $tj) {
                        if (preg_match('/^\((.*)\)\s*Tj$/s', trim($tj), $inner)) {
                            $chunks[] = $this->unescapePdfString($inner[1]);
                        }
                    }
                }
                if (preg_match_all('/\[(.*?)\]\s*TJ/s', $decoded, $tjArrMatches)) {
                    foreach ($tjArrMatches[1] as $arrContent) {
                        if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/s', $arrContent, $parts)) {
                            $line = '';
                            foreach ($parts[0] as $p) {
                                $line .= $this->unescapePdfString(substr($p, 1, -1));
                            }
                            if ($line !== '') {
                                $chunks[] = $line;
                            }
                        }
                    }
                }
            }
        }

        // Falls unkomprimierte Textblöcke außerhalb von Streams liegen
        if ($chunks === [] && preg_match_all('/\(([^()\\\\]{3,200})\)\s*Tj/', $pdfBytes, $directMatches)) {
            foreach ($directMatches[1] as $m) {
                $chunks[] = $this->unescapePdfString($m);
            }
        }

        return $this->normalizeText(implode("\n", $chunks));
    }

    private function unescapePdfString(string $str): string
    {
        $str = str_replace(
            ['\\n', '\\r', '\\t', '\\(', '\\)', '\\\\'],
            ["\n", "\r", "\t", '(', ')', '\\'],
            $str
        );
        return $str;
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', $text) ?? $text;
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        $text = trim($text);

        if (strlen($text) > self::MAX_EXTRACTED_CHARS) {
            $text = substr($text, 0, self::MAX_EXTRACTED_CHARS);
        }

        return $text;
    }
}
