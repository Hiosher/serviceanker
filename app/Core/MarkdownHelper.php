<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Leichtgewichtiger, sicherer Markdown-nach-HTML Konverter
 * zur Darstellung von Handbüchern und Wissensartikeln im ServiceAnker-Design.
 */
final class MarkdownHelper
{
    public static function render(string $markdown): string
    {
        // 1. Zeilenenden normalisieren
        $text = str_replace(["\r\n", "\r"], "\n", $markdown);

        // 2. Fenced Code Blocks schützen
        $codeBlocks = [];
        $text = preg_replace_callback('/```([a-zA-Z0-9_-]*)\n(.*?)```/s', function ($matches) use (&$codeBlocks): string {
            $lang = htmlspecialchars(trim($matches[1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $code = htmlspecialchars($matches[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $key = '___CODEBLOCK_' . count($codeBlocks) . '___';
            $class = $lang !== '' ? ' class="language-' . $lang . '"' : '';
            $codeBlocks[$key] = '<pre class="bg-dark text-light p-3 rounded my-3" style="overflow-x:auto;"><code' . $class . '>' . $code . '</code></pre>';
            return $key;
        }, $text) ?? $text;

        // 3. Inline Code schützen
        $inlineCodes = [];
        $text = preg_replace_callback('/`([^`]+)`/', function ($matches) use (&$inlineCodes): string {
            $code = htmlspecialchars($matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $key = '___INLINECODE_' . count($inlineCodes) . '___';
            $inlineCodes[$key] = '<code class="bg-light px-1 py-0 rounded text-danger" style="font-size:0.9em;">' . $code . '</code>';
            return $key;
        }, $text) ?? $text;

        // 4. GitHub-Style Alerts verarbeiten (> [!NOTE], > [!IMPORTANT], > [!WARNING], > [!CAUTION], > [!TIP])
        $text = preg_replace_callback('/>\s*\[!(NOTE|IMPORTANT|WARNING|CAUTION|TIP)\]\s*\n((?:>.*\n?)*)/i', function ($matches): string {
            $type = strtoupper($matches[1]);
            $bodyLines = explode("\n", $matches[2]);
            $cleanLines = [];
            foreach ($bodyLines as $line) {
                $cleanLines[] = preg_replace('/^>\s?/', '', $line);
            }
            $body = trim(implode("\n", $cleanLines));

            $alertClasses = [
                'NOTE'      => 'alert-info',
                'IMPORTANT' => 'alert-primary',
                'TIP'       => 'alert-success',
                'WARNING'   => 'alert-warning',
                'CAUTION'   => 'alert-danger',
            ];
            $alertClass = $alertClasses[$type] ?? 'alert-info';
            $title = match ($type) {
                'NOTE'      => 'Hinweis',
                'IMPORTANT' => 'Wichtig',
                'TIP'       => 'Tipp',
                'WARNING'   => 'Warnung',
                'CAUTION'   => 'Achtung',
                default     => 'Information',
            };

            return '<div class="alert ' . $alertClass . ' my-3 p-3 border-start border-4 rounded">'
                 . '<strong>' . $title . ':</strong> ' . nl2br($body)
                 . '</div>';
        }, $text) ?? $text;

        // 5. Reguläre Blockquotes
        $text = preg_replace_callback('/(?:^>.*(?:\n|$))+/m', function ($matches): string {
            $lines = explode("\n", trim($matches[0]));
            $clean = [];
            foreach ($lines as $line) {
                $clean[] = preg_replace('/^>\s?/', '', $line);
            }
            return '<blockquote class="border-start border-3 ps-3 text-muted my-3">' . implode('<br>', $clean) . '</blockquote>';
        }, $text) ?? $text;

        // 6. Überschriften (# bis ####) mit Anker-IDs
        $text = preg_replace_callback('/^(#{1,4})\s+(.+)$/m', function ($matches): string {
            $level = strlen($matches[1]);
            $title = trim($matches[2]);
            
            // Slug für Anchor-Links berechnen
            $slug = strtolower(strip_tags($title));
            $slug = preg_replace('/[^a-z0-9_-]+/u', '-', $slug);
            $slug = trim((string) $slug, '-');

            $classes = match ($level) {
                1 => 'h2 mt-4 mb-3 border-bottom pb-2',
                2 => 'h3 mt-4 mb-2 border-bottom pb-1',
                3 => 'h4 mt-3 mb-2 text-primary',
                4 => 'h5 mt-2 mb-1',
                default => '',
            };

            return "<h{$level} id=\"{$slug}\" class=\"{$classes}\">{$title}</h{$level}>";
        }, $text) ?? $text;

        // 7. Tabellen verarbeiten
        $text = preg_replace_callback('/((?:\|.+?\|\n?)+)/s', function ($matches): string {
            $lines = array_filter(array_map('trim', explode("\n", trim($matches[1]))));
            if (count($lines) < 2) {
                return $matches[1];
            }

            $html = '<div class="table-responsive my-3"><table class="table table-bordered table-striped table-hover">';
            $isHeader = true;

            foreach ($lines as $line) {
                // Trennzeile (| :--- | :--- |) überspringen
                if (preg_match('/^\|[\s\:\-\|]+$/', $line)) {
                    $isHeader = false;
                    continue;
                }

                $cells = array_values(array_filter(explode('|', $line), fn($c) => $c !== ''));
                if (empty($cells)) {
                    continue;
                }

                if ($isHeader) {
                    $html .= '<thead><tr>';
                    foreach ($cells as $cell) {
                        $html .= '<th class="bg-light">' . trim($cell) . '</th>';
                    }
                    $html .= '</tr></thead><tbody>';
                } else {
                    $html .= '<tr>';
                    foreach ($cells as $cell) {
                        $html .= '<td>' . trim($cell) . '</td>';
                    }
                    $html .= '</tr>';
                }
            }

            $html .= '</tbody></table></div>';
            return $html;
        }, $text) ?? $text;

        // 8. Horizontale Trennlinien
        $text = preg_replace('/^---$/m', '<hr class="my-4">', $text) ?? $text;

        // 9. Textauszeichnungen (Fett, Kursiv)
        $text = preg_replace('/\*\*(.*?)\*\*/s', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/\*([^\*]+)\*/', '<em>$1</em>', $text) ?? $text;

        // 10. Links [Text](URL)
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function ($matches): string {
            $label = $matches[1];
            $url = htmlspecialchars($matches[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return "<a href=\"{$url}\" class=\"text-primary text-decoration-none\">{$label}</a>";
        }, $text) ?? $text;

        // 11. Ungeordnete Listen (- oder *)
        $text = preg_replace_callback('/(?:^[ \t]*[\-\*]\s+.+(?:\n|$))+/m', function ($matches): string {
            $items = explode("\n", trim($matches[0]));
            $html = '<ul class="my-2">';
            foreach ($items as $item) {
                $cleaned = preg_replace('/^[ \t]*[\-\*]\s+/', '', trim($item));
                if ($cleaned !== '') {
                    $html .= '<li>' . $cleaned . '</li>';
                }
            }
            $html .= '</ul>';
            return $html;
        }, $text) ?? $text;

        // 12. Absätze formatieren (Leerzeilen)
        $paragraphs = explode("\n\n", $text);
        $finalParts = [];
        foreach ($paragraphs as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            // Wenn der Block bereits mit HTML-Tags beginnt, nicht in <p> kapseln
            if (preg_match('/^<(h[1-6]|div|table|ul|ol|pre|blockquote|hr)/i', $p) || str_starts_with($p, '___CODEBLOCK_')) {
                $finalParts[] = $p;
            } else {
                $finalParts[] = '<p class="mb-3" style="line-height:1.7;">' . nl2br($p) . '</p>';
            }
        }
        $text = implode("\n", $finalParts);

        // 13. Inline-Codes wieder einsetzen
        foreach ($inlineCodes as $key => $html) {
            $text = str_replace($key, $html, $text);
        }

        // 14. Code-Blöcke wieder einsetzen
        foreach ($codeBlocks as $key => $html) {
            $text = str_replace($key, $html, $text);
        }

        return $text;
    }
}
