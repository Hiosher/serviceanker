<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Leichtgewichtiger, sicherer Markdown-nach-HTML Konverter
 * zur Darstellung von Handbüchern und Wissensartikeln im ServiceAnker-Design.
 *
 * Unterstützt:
 * - Dynamische Ersetzung von System-URLs durch APP_URL (.env)
 * - Mermaid.js Architektur- und State-Diagramme
 * - Exakte GFM-Anker (Sprungmarken / Inhaltsverzeichnis) mit Fallback
 * - Erweiterte Tabellen mit Ausrichtung und responsivem Wrapper
 * - GitHub-Style Alerts (> [!NOTE], [!IMPORTANT], etc.)
 * - Codeblöcke mit Sprachanzeige
 */
final class MarkdownHelper
{
    public static function render(string $markdown, ?string $docBasePath = null, ?string $currentDoc = null): string
    {
        if ($docBasePath === null) {
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $hasAdminAccess = Session::hasPermission('system.settings') || in_array($roleSlug, ['admin', 'revisor'], true);
            $docBasePath = $hasAdminAccess ? '/documentation/admin' : '/documentation/user';
        }
        // 1. Zeilenenden normalisieren
        $text = str_replace(["\r\n", "\r"], "\n", $markdown);

        // 2. Dynamische URL-Ersetzung: APP_URL aus .env
        $appUrl = rtrim((string) Env::get('APP_URL', 'http://localhost:8080'), '/');
        if ($appUrl !== '' && $appUrl !== 'http://localhost:8080') {
            $text = str_replace('http://localhost:8080', $appUrl, $text);
        }
        if ($appUrl !== '') {
            $text = str_replace(['https://itsm.ihre-domain.de', 'https://itsm.beispiel-domain.de', 'https://itsm.example.com'], $appUrl, $text);
        }

        // 3. Fenced Code Blocks & Mermaid schützen (kryptografisches Nonce verhindert Platzhalter-Injektion)
        $tokenNonce = bin2hex(random_bytes(8));
        $codeBlockPrefix = '___CODEBLOCK_' . $tokenNonce . '_';
        $inlineCodePrefix = '___INLINECODE_' . $tokenNonce . '_';

        $codeBlocks = [];
        $text = preg_replace_callback('/```([a-zA-Z0-9_-]*)\n(.*?)```/s', function ($matches) use (&$codeBlocks, $codeBlockPrefix): string {
            $rawLang = trim($matches[1]);
            $lang = htmlspecialchars($rawLang, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $code = htmlspecialchars($matches[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $key = $codeBlockPrefix . count($codeBlocks) . '___';

            if (strtolower($rawLang) === 'mermaid') {
                $codeBlocks[$key] = NativeDiagramRenderer::render($matches[2], LocaleContext::current());
                return $key;
            }

            $class = $lang !== '' ? ' class="language-' . $lang . '"' : '';
            $langBadge = $lang !== '' ? '<span class="badge bg-secondary position-absolute top-0 end-0 m-2 text-uppercase" style="font-size:0.65rem; opacity:0.8;">' . $lang . '</span>' : '';
            $codeBlocks[$key] = '<div class="code-block-wrapper position-relative my-3">'
                . $langBadge
                . '<pre class="bg-dark text-light p-3 rounded mb-0" style="overflow-x:auto;"><code' . $class . '>' . $code . '</code></pre>'
                . '</div>';
            return $key;
        }, $text) ?? $text;

        // 4. Inline Code schützen
        $inlineCodes = [];
        $text = preg_replace_callback('/`([^`]+)`/', function ($matches) use (&$inlineCodes, $inlineCodePrefix): string {
            $code = htmlspecialchars($matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $key = $inlineCodePrefix . count($inlineCodes) . '___';
            $inlineCodes[$key] = '<code class="bg-light px-1 py-0 rounded text-danger" style="font-size:0.9em;">' . $code . '</code>';
            return $key;
        }, $text) ?? $text;

        // 4.2 Markdown-Referenz-Link-Definitionen ([label]: url) extrahieren (z. B. Keep-a-Changelog-Vergleichslinks)
        $refLinks = [];
        $text = preg_replace_callback(
            '/^[ ]{0,3}\[([^\[\]\n]+)\]:[ \t]+<?([^\s<>"]+)>?[ \t]*(?:\n|$)/m',
            static function (array $matches) use (&$refLinks): string {
                $key = strtolower(trim($matches[1]));
                if ($key !== '' && !isset($refLinks[$key])) {
                    $refLinks[$key] = trim($matches[2]);
                }
                return '';
            },
            $text
        ) ?? $text;

        // 4.5 Mathematische Formeln & LaTeX-Symbole ($$display$$ und $inline$)
        $text = preg_replace_callback('/\$\$(.+?)\$\$/s', function ($matches): string {
            return self::renderMath($matches[1], true);
        }, $text) ?? $text;

        $text = preg_replace_callback('/\$([^\$\n]+?)\$/', function ($matches): string {
            return self::renderMath($matches[1], false);
        }, $text) ?? $text;

        // 5. GitHub-Style Alerts verarbeiten (> [!NOTE], > [!IMPORTANT], > [!WARNING], > [!CAUTION], > [!TIP])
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
            $titleKey = match ($type) {
                'NOTE'      => 'common.documentation.alert_note',
                'IMPORTANT' => 'common.documentation.alert_important',
                'TIP'       => 'common.documentation.alert_tip',
                'WARNING'   => 'common.documentation.alert_warning',
                'CAUTION'   => 'common.documentation.alert_caution',
                default     => 'common.documentation.alert_info',
            };
            $title = Translator::trans($titleKey);

            return '<div class="alert ' . $alertClass . ' my-3 p-3 border-start border-4 rounded">'
                 . '<strong>' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ':</strong> ' . nl2br($body)
                 . '</div>';
        }, $text) ?? $text;

        // 6. Reguläre Blockquotes
        $text = preg_replace_callback('/(?:^>.*(?:\n|$))+/m', function ($matches): string {
            $lines = explode("\n", trim($matches[0]));
            $clean = [];
            foreach ($lines as $line) {
                $clean[] = preg_replace('/^>\s?/', '', $line);
            }
            return '<blockquote class="border-start border-3 ps-3 text-muted my-3">' . implode('<br>', $clean) . '</blockquote>';
        }, $text) ?? $text;

        // 7. Überschriften (# bis ####) mit exakten Slugs und Anker-IDs
        $text = preg_replace_callback('/^(#{1,4})\s+(.+)$/m', function ($matches): string {
            $level = strlen($matches[1]);
            $title = trim($matches[2]);
            $slug = self::slugify($title);

            $sectionAttr = '';
            if (preg_match('/^(\d+(?:\.\d+)*)/', $title, $secMatches)) {
                $cleanSec = str_replace('.', '', $secMatches[1]);
                $sectionAttr = ' data-section="' . $cleanSec . '"';
            }

            $classes = match ($level) {
                1 => 'h2 mt-4 mb-3 border-bottom pb-2',
                2 => 'h3 mt-4 mb-2 border-bottom pb-1',
                3 => 'h4 mt-3 mb-2 text-primary',
                4 => 'h5 mt-2 mb-1',
                default => '',
            };

            $anchorTitle = htmlspecialchars(Translator::trans('common.documentation.heading_anchor_title'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $anchorLink = '<a href="#' . $slug . '" class="heading-anchor text-muted ms-2" title="' . $anchorTitle . '" style="text-decoration:none;font-size:0.8em;opacity:0.35;">#</a>';

            return "\n\n<h{$level} id=\"{$slug}\"{$sectionAttr} class=\"{$classes} doc-heading\">{$title}{$anchorLink}</h{$level}>\n\n";
        }, $text) ?? $text;

        // 8. Tabellen sicher zeilenweise verarbeiten (/m)
        $text = preg_replace_callback('/(?:^[ \t]*\|.+?\|[ \t]*(?:\n|$))+/m', function ($matches): string {
            $rawTable = trim($matches[0]);
            $lines = array_filter(array_map('trim', explode("\n", $rawTable)));
            if (count($lines) < 2) {
                return $rawTable;
            }

            $html = '<div class="table-responsive my-3 shadow-sm border rounded"><table class="table table-bordered table-striped table-hover mb-0">';
            $isHeader = true;
            $alignments = [];

            foreach ($lines as $line) {
                // Trennzeile (| :--- | :---: | ---: |) erkennen und Spaltenausrichtung extrahieren
                if (preg_match('/^\|[\s\:\-\|]+$/', $line)) {
                    $isHeader = false;
                    $alignCols = explode('|', trim($line, '|'));
                    foreach ($alignCols as $idx => $col) {
                        $c = trim($col);
                        if (str_starts_with($c, ':') && str_ends_with($c, ':')) {
                            $alignments[$idx] = 'center';
                        } elseif (str_ends_with($c, ':')) {
                            $alignments[$idx] = 'right';
                        } else {
                            $alignments[$idx] = 'left';
                        }
                    }
                    continue;
                }

                // Normale Tabellenzeile parsen
                $stripped = preg_replace('/^\||\|$/', '', $line);
                $cells = explode('|', (string) $stripped);

                if ($isHeader) {
                    $html .= '<thead class="table-light"><tr>';
                    foreach ($cells as $idx => $cell) {
                        $alignStyle = isset($alignments[$idx]) ? ' style="text-align:' . $alignments[$idx] . ';"' : '';
                        $html .= '<th' . $alignStyle . ' class="bg-light fw-bold py-2 px-3">' . trim($cell) . '</th>';
                    }
                    $html .= '</tr></thead><tbody>';
                } else {
                    $html .= '<tr>';
                    foreach ($cells as $idx => $cell) {
                        $alignStyle = isset($alignments[$idx]) ? ' style="text-align:' . $alignments[$idx] . ';"' : '';
                        $html .= '<td' . $alignStyle . ' class="py-2 px-3 align-top">' . trim($cell) . '</td>';
                    }
                    $html .= '</tr>';
                }
            }

            $html .= '</tbody></table></div>';
            return $html;
        }, $text) ?? $text;

        // 9. Horizontale Trennlinien
        $text = preg_replace('/^---$/m', "\n\n<hr class=\"my-4\">\n\n", $text) ?? $text;

        // 10. Links [Text](URL) & Interne Handbuch-Verlinkungen
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function ($matches) use ($docBasePath, $currentDoc): string {
            $label = $matches[1];
            $url = self::normalizeDocLink($matches[2], $docBasePath, $currentDoc);

            $escapedUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $isExternal = str_starts_with($url, 'http://') || str_starts_with($url, 'https://');
            $target = $isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';
            return "<a href=\"{$escapedUrl}\"{$target} class=\"text-primary text-decoration-none\">{$label}</a>";
        }, $text) ?? $text;

        // 10.2 Referenz-Links ([Text][Label] und [Label]) ausschließlich außerhalb von HTML-Tags auflösen
        if ($refLinks !== []) {
            $segments = preg_split('/(<[^>]+>)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (is_array($segments)) {
                $buildRefAnchor = static function (string $label, string $rawUrl) use ($docBasePath, $currentDoc): string {
                    $url = self::normalizeDocLink($rawUrl, $docBasePath, $currentDoc);
                    $escapedUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $isExternal = str_starts_with($url, 'http://') || str_starts_with($url, 'https://');
                    $target = $isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';
                    return "<a href=\"{$escapedUrl}\"{$target} class=\"text-primary text-decoration-none\">{$label}</a>";
                };
                foreach ($segments as $idx => $seg) {
                    if ($seg === '' || $seg[0] === '<') {
                        continue;
                    }
                    $seg = preg_replace_callback('/\[([^\[\]\n]+)\]\[([^\[\]\n]+)\]/', static function (array $m) use ($refLinks, $buildRefAnchor): string {
                        $key = strtolower(trim($m[2]));
                        return isset($refLinks[$key]) ? $buildRefAnchor($m[1], $refLinks[$key]) : $m[0];
                    }, $seg) ?? $seg;
                    $seg = preg_replace_callback('/(?<!!)\[([^\[\]\n]+)\](?![(\[])/', static function (array $m) use ($refLinks, $buildRefAnchor): string {
                        $key = strtolower(trim($m[1]));
                        return isset($refLinks[$key]) ? $buildRefAnchor($m[1], $refLinks[$key]) : $m[0];
                    }, $seg) ?? $seg;
                    $segments[$idx] = $seg;
                }
                $text = implode('', $segments);
            }
        }

        // 10.5 Vorhandene HTML <a href="..."> Tags ebenfalls standardisieren und Event-Handler entfernen
        $text = preg_replace_callback('/<a\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)>/i', function ($matches) use ($docBasePath, $currentDoc): string {
            $sanitizedTag = self::sanitizeHtmlTag('<a' . $matches[1] . '>', $docBasePath, $currentDoc);
            return $sanitizedTag;
        }, $text) ?? $text;

        // 11. Fettdruck (**Text**)
        $text = preg_replace('/\*\*(.*?)\*\*/s', '<strong>$1</strong>', $text) ?? $text;

        // 12. Listen (Geordnet, Ungeordnet, Geschachtelt, Checklisten)
        $text = self::parseLists($text);

        // 13. Kursivschrift (*Text*) - sicher nach Listen, um Bullet-Marker nicht zu beschädigen
        $text = preg_replace('/(?<![\*\w])\*(?!\s)([^\*\n]+?)(?<!\s)\*(?![\*\w])/', '<em>$1</em>', $text) ?? $text;

        // 14. Absätze formatieren (Leerzeilen)
        $paragraphs = explode("\n\n", $text);
        $finalParts = [];
        foreach ($paragraphs as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            // Wenn der Block bereits mit HTML-Tags beginnt, nicht in <p> kapseln
            if (preg_match('/^<(h[1-6]|div|table|ul|ol|pre|blockquote|hr)/i', $p) || str_starts_with($p, $codeBlockPrefix)) {
                $finalParts[] = $p;
            } else {
                $finalParts[] = '<p class="mb-3" style="line-height:1.7;">' . nl2br($p) . '</p>';
            }
        }
        $text = implode("\n", $finalParts);

        // 15. Inline-Codes wieder einsetzen
        foreach ($inlineCodes as $key => $html) {
            $text = str_replace($key, $html, $text);
        }

        // 15.5 Abschließendes HTML5-Allowlist-Post-Sanitizing (MED-08):
        // Läuft bewusst NACH Link-Expansion und Inline-Code-Wiedereinsetzung (schließt Attribut-Breakouts
        // und Unmatched-Quote-Bypasses wie <svg/onload=... x=">) und VOR Wiedereinsetzung der
        // kryptografisch geschützten Code-/Mermaid-SVG-Platzhalter ($codeBlocks).
        $text = self::sanitizeRenderedHtml($text, $docBasePath, $currentDoc);

        // 16. Code-Blöcke & Mermaid wieder einsetzen (SA-L05 / SA-AUD-H07: quote-bewusst, niemals innerhalb von HTML-Tags/-Attributen)
        if ($codeBlocks !== []) {
            $text = self::expandCodeBlocksOutsideTags($text, $codeBlocks);
        }

        return $text;
    }

    /**
     * Ersetzt kryptografisch geschützte Codeblock-Platzhalter ausschließlich außerhalb von HTML-Tags.
     * Berücksichtigt einfach/doppelt gequotete Attributwerte (inkl. unescapeter `>`-Zeichen aus
     * PHP 8.4+ \Dom\HTMLDocument-Serialisierung), sodass Attribut-Breakouts ausgeschlossen sind.
     *
     * @param array<string, string> $codeBlocks
     */
    private static function expandCodeBlocksOutsideTags(string $html, array $codeBlocks): string
    {
        if ($codeBlocks === [] || $html === '') {
            return $html;
        }

        $len = strlen($html);
        $i = 0;
        $out = '';

        while ($i < $len) {
            $ltPos = strpos($html, '<', $i);
            if ($ltPos === false) {
                $out .= strtr(substr($html, $i), $codeBlocks);
                break;
            }

            if ($ltPos > $i) {
                $out .= strtr(substr($html, $i, $ltPos - $i), $codeBlocks);
            }

            if (substr($html, $ltPos, 4) === '<!--') {
                $endComment = strpos($html, '-->', $ltPos + 4);
                if ($endComment === false) {
                    $out .= substr($html, $ltPos);
                    break;
                }
                $out .= substr($html, $ltPos, ($endComment + 3) - $ltPos);
                $i = $endComment + 3;
                continue;
            }

            $p = $ltPos + 1;
            if ($p < $len && $html[$p] === '/') {
                $p++;
            }
            if ($p >= $len || !ctype_alpha($html[$p])) {
                $out .= '<';
                $i = $ltPos + 1;
                continue;
            }

            $quote = null;
            $tagEnd = null;
            while ($p < $len) {
                $ch = $html[$p];
                if ($quote !== null) {
                    if ($ch === $quote) {
                        $quote = null;
                    }
                } elseif ($ch === '"' || $ch === "'") {
                    $quote = $ch;
                } elseif ($ch === '>') {
                    $tagEnd = $p;
                    break;
                }
                $p++;
            }

            if ($tagEnd === null) {
                $out .= substr($html, $ltPos);
                break;
            }

            $out .= substr($html, $ltPos, ($tagEnd + 1) - $ltPos);
            $i = $tagEnd + 1;
        }

        return $out;
    }

    /**
     * Erlaubte HTML-Tags für die gerenderte Markdown-Ausgabe.
     */
    private const ALLOWED_HTML_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'code', 'pre',
        'blockquote', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'a', 'img', 'span',
        'div', 'details', 'summary', 'sup', 'sub', 'kbd', 'mark', 'input',
    ];

    /**
     * Gefährliche HTML-Container-Tags, deren gesamter Inhalt samt Kinderknoten verworfen wird.
     */
    private const STRIP_WITH_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math',
        'applet', 'frameset', 'noscript', 'template', 'title', 'textarea',
    ];

    private const VOID_HTML_TAGS = ['br', 'hr', 'img', 'input'];

    private const ALLOWED_HTML_ATTRS = [
        'href', 'src', 'alt', 'title', 'class', 'id', 'colspan', 'rowspan',
        'align', 'width', 'height', 'open', 'target', 'rel', 'data-section',
        'style', 'type', 'disabled', 'checked',
    ];

    private const ALLOWED_STYLE_PROPERTIES = [
        'text-align', 'line-height', 'font-size', 'opacity', 'text-decoration',
        'font-family', 'font-weight', 'color', 'letter-spacing', 'overflow-x',
    ];

    /**
     * Post-Sanitizer für gerendertes HTML (MED-08):
     * Nutzt primär PHP 8.4+ Dom\HTMLDocument (nativer HTML5-Parser) und fällt auf minimalen
     * Hosts ohne ext-dom auf eine zeichenbasierte HTML5-Tokenizer-Zustandsmaschine zurück.
     */
    private static function sanitizeRenderedHtml(string $html, ?string $docBasePath = null, ?string $currentDoc = null): string
    {
        if (class_exists(\Dom\HTMLDocument::class)) {
            $domResult = self::sanitizeHtmlWithDomDocument($html, $docBasePath, $currentDoc);
            if ($domResult !== null) {
                return $domResult;
            }
        }

        return self::sanitizeHtmlWithStateMachine($html, $docBasePath, $currentDoc);
    }

    /**
     * HTML5-DOM-basierter Allowlist-Sanitizer über PHP 8.4+ \Dom\HTMLDocument.
     */
    private static function sanitizeHtmlWithDomDocument(string $html, ?string $docBasePath, ?string $currentDoc): ?string
    {
        try {
            $doc = \Dom\HTMLDocument::createFromString(
                '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>',
                LIBXML_NOERROR
            );
            $body = $doc->body;
            if ($body === null) {
                return null;
            }

            self::sanitizeDomNodeChildren($body, $docBasePath, $currentDoc);
            return $body->innerHTML;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function sanitizeDomNodeChildren(\Dom\Node $parent, ?string $docBasePath, ?string $currentDoc): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node instanceof \Dom\Comment) {
                $parent->removeChild($node);
                continue;
            }
            if (!($node instanceof \Dom\Element)) {
                continue;
            }

            $tagName = strtolower($node->localName);
            if (in_array($tagName, self::STRIP_WITH_CONTENT_TAGS, true)) {
                $parent->removeChild($node);
                continue;
            }

            if (!in_array($tagName, self::ALLOWED_HTML_TAGS, true)) {
                self::sanitizeDomNodeChildren($node, $docBasePath, $currentDoc);
                while ($node->firstChild !== null) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            // <input> ausschließlich als deaktivierte GFM-Tasklist-Checkbox zulassen
            if ($tagName === 'input') {
                $inputType = strtolower(trim((string) $node->getAttribute('type')));
                if ($inputType !== 'checkbox') {
                    $parent->removeChild($node);
                    continue;
                }
            }

            $rawAttrs = [];
            foreach ($node->attributes as $attr) {
                $rawAttrs[strtolower($attr->name)] = (string) $attr->value;
            }
            while ($node->attributes->length > 0) {
                $firstAttr = $node->attributes->item(0);
                if ($firstAttr === null) {
                    break;
                }
                $node->removeAttribute($firstAttr->name);
            }

            $cleanAttrs = self::filterAllowedAttributes($tagName, $rawAttrs, $docBasePath, $currentDoc);
            foreach ($cleanAttrs as $attrName => $attrVal) {
                $node->setAttribute($attrName, $attrVal);
            }

            self::sanitizeDomNodeChildren($node, $docBasePath, $currentDoc);
        }
    }

    /**
     * Zeichenbasierte HTML5-Tokenizer-Zustandsmaschine (Fallback ohne ext-dom).
     * Verarbeitet Unmatched Quotes (<svg/onload=x x=">), Slash-Trenner (<img/src=x/onerror=y>)
     * und ungeschlossene Tags deterministisch ohne Regex-Backtracking-Fallen.
     */
    private static function sanitizeHtmlWithStateMachine(string $html, ?string $docBasePath, ?string $currentDoc): string
    {
        $len = strlen($html);
        $i = 0;
        $out = '';
        $skipUntilCloseTag = null;

        while ($i < $len) {
            if ($skipUntilCloseTag !== null) {
                $closePattern = '/<\/\s*' . preg_quote($skipUntilCloseTag, '/') . '\b[^>]*>/i';
                if (preg_match($closePattern, $html, $cm, PREG_OFFSET_CAPTURE, $i) === 1) {
                    $i = (int) $cm[0][1] + strlen($cm[0][0]);
                    $skipUntilCloseTag = null;
                    continue;
                }
                // Ungeschlossener gefährlicher Container-Tag (z. B. <style a=">...) -> Rest verwerfen
                break;
            }

            $ltPos = strpos($html, '<', $i);
            if ($ltPos === false) {
                $out .= substr($html, $i);
                break;
            }

            if ($ltPos > $i) {
                $out .= substr($html, $i, $ltPos - $i);
            }

            // HTML-Kommentare vollständig entfernen
            if (substr($html, $ltPos, 4) === '<!--') {
                $endComment = strpos($html, '-->', $ltPos + 4);
                $i = $endComment === false ? $len : $endComment + 3;
                continue;
            }

            // Prüfen, ob es ein Tag-Start (<tag oder </tag) ist
            $p = $ltPos + 1;
            $isClosing = false;
            if ($p < $len && $html[$p] === '/') {
                $isClosing = true;
                $p++;
            }

            if ($p >= $len || !ctype_alpha($html[$p])) {
                // Kein HTML-Tag (z. B. "a < b") -> sicher escapen
                $out .= '&lt;';
                $i = $ltPos + 1;
                continue;
            }

            // Tag-Name lesen
            $nameStart = $p;
            while ($p < $len && (ctype_alnum($html[$p]) || $html[$p] === '-' || $html[$p] === ':')) {
                $p++;
            }
            $tagName = strtolower(substr($html, $nameStart, $p - $nameStart));

            // Attribute mit echtem Quote-Zustand parsen bis schließendes '>' oder EOF
            $rawAttrs = [];
            $selfClosing = false;
            $closedProperly = false;

            while ($p < $len) {
                // Whitespace & '/' Trenner überspringen
                while ($p < $len && (ctype_space($html[$p]) || $html[$p] === '/')) {
                    if ($html[$p] === '/') {
                        $selfClosing = true;
                    }
                    $p++;
                }
                if ($p >= $len) {
                    break;
                }
                if ($html[$p] === '>') {
                    $closedProperly = true;
                    $p++;
                    break;
                }
                $selfClosing = false;

                // Attributname lesen
                $attrStart = $p;
                while ($p < $len && !ctype_space($html[$p]) && $html[$p] !== '=' && $html[$p] !== '>' && $html[$p] !== '/') {
                    $p++;
                }
                $attrName = strtolower(substr($html, $attrStart, $p - $attrStart));
                if ($attrName === '') {
                    $p++;
                    continue;
                }

                // Whitespace nach Attributname
                while ($p < $len && ctype_space($html[$p])) {
                    $p++;
                }

                $attrVal = '';
                if ($p < $len && $html[$p] === '=') {
                    $p++;
                    while ($p < $len && ctype_space($html[$p])) {
                        $p++;
                    }
                    if ($p < $len && ($html[$p] === '"' || $html[$p] === "'")) {
                        $quote = $html[$p];
                        $p++;
                        $valStart = $p;
                        $quoteEnd = strpos($html, $quote, $p);
                        if ($quoteEnd === false) {
                            // Unmatched Quote! Tag ist defekt -> restlichen Tag bis '>' oder EOF verwerfen
                            $gtFallback = strpos($html, '>', $p);
                            $p = $gtFallback === false ? $len : $gtFallback + 1;
                            $closedProperly = false;
                            break;
                        }
                        $attrVal = substr($html, $valStart, $quoteEnd - $valStart);
                        $p = $quoteEnd + 1;
                    } else {
                        $valStart = $p;
                        while ($p < $len && !ctype_space($html[$p]) && $html[$p] !== '>') {
                            // Slash-getrennte Folgeattribute wie <img/src=x/onerror=alert(1)> sauber trennen
                            if ($html[$p] === '/' && preg_match('/^\/[a-zA-Z][a-zA-Z0-9:-]*\s*=/', substr($html, $p, 64)) === 1) {
                                break;
                            }
                            $p++;
                        }
                        $attrVal = substr($html, $valStart, $p - $valStart);
                    }
                }

                $rawAttrs[$attrName] = html_entity_decode($attrVal, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            $i = $p;

            // Defekter / ungeschlossener Tag (inkl. Unmatched Quote wie <svg/onload=1 x=">) -> bei verbotenem Tag komplett verwerfen!
            if (!$closedProperly) {
                if (!$isClosing && in_array($tagName, self::STRIP_WITH_CONTENT_TAGS, true)) {
                    $skipUntilCloseTag = $tagName;
                }
                continue;
            }

            if (in_array($tagName, self::STRIP_WITH_CONTENT_TAGS, true)) {
                if (!$isClosing && !$selfClosing) {
                    $skipUntilCloseTag = $tagName;
                }
                continue;
            }

            if (!in_array($tagName, self::ALLOWED_HTML_TAGS, true)) {
                continue;
            }

            if ($isClosing) {
                if (!in_array($tagName, self::VOID_HTML_TAGS, true)) {
                    $out .= "</{$tagName}>";
                }
                continue;
            }

            if ($tagName === 'input') {
                $inputType = strtolower(trim($rawAttrs['type'] ?? ''));
                if ($inputType !== 'checkbox') {
                    continue;
                }
            }

            $cleanAttrs = self::filterAllowedAttributes($tagName, $rawAttrs, $docBasePath, $currentDoc);
            $renderedAttrs = '';
            foreach ($cleanAttrs as $k => $v) {
                if (($k === 'open' || $k === 'disabled' || $k === 'checked') && $v === '') {
                    $renderedAttrs .= ' ' . $k;
                } else {
                    $renderedAttrs .= ' ' . $k . '="' . htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
                }
            }

            $out .= "<{$tagName}{$renderedAttrs}>";
        }

        return $out;
    }

    /**
     * Filtert und normalisiert HTML-Attribute streng nach Allowlist.
     *
     * @param array<string, string> $rawAttrs
     * @return array<string, string>
     */
    private static function filterAllowedAttributes(string $tagName, array $rawAttrs, ?string $docBasePath, ?string $currentDoc): array
    {
        $out = [];
        // SA-AUD-H07: Codeblock-Platzhalter aus allen Attributwerten entfernen (Defense-in-Depth gegen Post-Sanitize-Expansion)
        $stripPlaceholders = static fn (string $v): string => preg_replace('/___CODEBLOCK_[0-9a-f]+_\d+___/', '', $v) ?? $v;

        if ($tagName === 'input') {
            $out['type'] = 'checkbox';
            $out['disabled'] = '';
            if (array_key_exists('checked', $rawAttrs)) {
                $out['checked'] = '';
            }
            if (isset($rawAttrs['class'])) {
                $out['class'] = trim($stripPlaceholders($rawAttrs['class']));
            }
            return $out;
        }

        foreach ($rawAttrs as $attrName => $rawVal) {
            if (str_starts_with($attrName, 'on') || !in_array($attrName, self::ALLOWED_HTML_ATTRS, true)) {
                continue;
            }
            if (in_array($attrName, ['type', 'disabled', 'checked'], true)) {
                continue;
            }
            $rawVal = $stripPlaceholders($rawVal);

            if ($attrName === 'href' || $attrName === 'src') {
                $sanitizedUrl = self::sanitizeUrlAttribute($rawVal);
                if ($attrName === 'href' && $docBasePath !== null && $sanitizedUrl !== '#') {
                    $out[$attrName] = self::sanitizeUrlAttribute(self::normalizeDocLink($sanitizedUrl, $docBasePath, $currentDoc));
                } else {
                    $out[$attrName] = $sanitizedUrl;
                }
            } elseif ($attrName === 'target') {
                $cleanTarget = strtolower(trim($rawVal));
                if (in_array($cleanTarget, ['_blank', '_self'], true)) {
                    $out['target'] = $cleanTarget;
                }
            } elseif ($attrName === 'style') {
                $safeStyle = self::sanitizeInlineStyle($rawVal);
                if ($safeStyle !== '') {
                    $out['style'] = $safeStyle;
                }
            } elseif ($attrName === 'open') {
                if ($tagName === 'details') {
                    $out['open'] = '';
                }
            } else {
                $out[$attrName] = $rawVal;
            }
        }

        // SA-L05: rel="noopener noreferrer" NACH der Attribut-Schleife erzwingen, damit ein späteres rel="opener" es nicht überschreibt
        if (($out['target'] ?? null) === '_blank') {
            $out['rel'] = 'noopener noreferrer';
        }

        return $out;
    }

    /**
     * Erlaubt ausschließlich harmlose, vom Markdown-Renderer selbst genutzte Inline-CSS-Eigenschaften.
     */
    private static function sanitizeInlineStyle(string $rawStyle): string
    {
        $cleanDecls = [];
        foreach (explode(';', $rawStyle) as $decl) {
            $decl = trim($decl);
            if ($decl === '' || !str_contains($decl, ':')) {
                continue;
            }
            [$prop, $val] = explode(':', $decl, 2);
            $prop = strtolower(trim($prop));
            $val = trim($val);
            if (!in_array($prop, self::ALLOWED_STYLE_PROPERTIES, true)) {
                continue;
            }
            $valLower = strtolower(preg_replace('/\s+/', '', $val) ?? '');
            if (
                $val === ''
                || str_contains($valLower, 'url(')
                || str_contains($valLower, 'expression(')
                || str_contains($valLower, 'javascript:')
                || str_contains($valLower, '@import')
                || strpbrk($val, "<>\"\\") !== false
            ) {
                continue;
            }
            $cleanDecls[] = $prop . ':' . $val;
        }
        return implode(';', $cleanDecls);
    }

    private static function sanitizeHtmlTag(string $tagFragment, ?string $docBasePath = null, ?string $currentDoc = null): string
    {
        return self::sanitizeHtmlWithStateMachine($tagFragment, $docBasePath, $currentDoc);
    }

    /**
     * Strikte URL-Allowlist analog View::safeHref() gegen Scheme-, Backslash- & C0-Smuggling (SA-AUD-L02).
     */
    private static function sanitizeUrlAttribute(string $rawUrl): string
    {
        $decoded = html_entity_decode($rawUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($decoded === '' || preg_match('/[\x00-\x1F\x7F]/', $decoded) === 1) {
            return '#';
        }
        $decoded = trim($decoded);
        if ($decoded === '') {
            return '#';
        }

        $lower = strtolower($decoded);
        if (
            str_starts_with($decoded, '//')
            || str_starts_with($decoded, '/\\')
            || str_starts_with($decoded, '\\/')
            || str_starts_with($decoded, '\\')
            || str_starts_with($lower, '/%5c')
            || str_starts_with($lower, '%5c%5c')
            || str_starts_with($lower, '%2f%2f')
            || str_starts_with($lower, '%5c/')
            // Unquoted HTML5-Attribute wie <img/src=x/onerror=alert(1)> binden '/on*=' in den URL-Wert ein
            || preg_match('#(?:^|/)on[a-z]+\s*=#i', $decoded) === 1
        ) {
            return '#';
        }

        // Fragment-Link (#section)
        if (str_starts_with($decoded, '#')) {
            return $decoded;
        }

        // Explizit erlaubte Protokolle (Allowlist: http, https, mailto)
        if (preg_match('/^(https?:\/\/|mailto:)/i', $decoded) === 1) {
            return $decoded;
        }

        // Andere explizite Protokoll-Präfixe (z. B. javascript:, vbscript:, data:, blob:, file:) strikt blockieren
        $beforeDelimiter = preg_split('/[\/?#]/', $decoded, 2)[0] ?? $decoded;
        if (str_contains($beforeDelimiter, ':')) {
            return '#';
        }

        return $decoded;
    }

    /**
     * Wandelt alle internen Dokumentations- und Markdown-Hyperlinks einheitlich in
     * das Format {$docBasePath}?doc=<relativer_pfad>#<anker> um.
     * Verhindert fehlerhafte Pfade wie /admin/hardening.md oder veraltete Routen.
     */
    public static function normalizeDocLink(string $url, string $docBasePath = '/documentation/admin', ?string $currentDoc = null): string
    {
        $url = self::sanitizeUrlAttribute($url);
        if ($url === '#' || $url === '' || str_starts_with($url, '#') || str_starts_with(strtolower($url), 'mailto:')) {
            return $url;
        }

        // Hash / Sprungmarke extrahieren
        $hash = '';
        if (str_contains($url, '#')) {
            [$urlPart, $hashPart] = explode('#', $url, 2);
            $url = $urlPart;
            $hash = '#' . $hashPart;
        }

        // Lokale Domain-Präfixe entfernen (z. B. http://localhost:8080 oder APP_URL)
        $appUrl = rtrim((string) Env::get('APP_URL', 'http://localhost:8080'), '/');
        if ($appUrl !== '') {
            $url = str_replace([$appUrl, 'http://localhost:8080', 'https://itsm.ihre-domain.de'], '', $url);
        }

        // Externe absolute URLs unberührt lassen
        if (preg_match('#^https?://#i', $url)) {
            return $url . $hash;
        }

        // Historische Handbuch- und Admin-Pfade auflösen
        if ($url === '/kb/manual/admin' || str_ends_with($url, '/kb/manual/admin')) {
            return $docBasePath . '?doc=ADMIN_MANUAL.md' . $hash;
        }
        if ($url === '/kb/manual/user' || str_ends_with($url, '/kb/manual/user')) {
            return $docBasePath . '?doc=USER_MANUAL.md' . $hash;
        }
        if ($url === '/admin/settings/documentation' || str_ends_with($url, '/admin/settings/documentation')) {
            return $docBasePath . '?doc=TECHNICAL_DOCUMENTATION.md' . $hash;
        }

        // Dokumentations-Center URLs vereinheitlichen (/admin/documentation, /documentation etc.)
        if (preg_match('#^/(?:admin/)?documentation(?:/(?:admin|user))?(?:\?.*)?$#', $url)) {
            if (preg_match('/[?&]doc=([^&#]+)/', $url, $m)) {
                return $docBasePath . '?doc=' . $m[1] . $hash;
            }
            return $docBasePath . $hash;
        }

        // Ungültige Pfade wie /admin/hardening.md abfangen
        if (str_starts_with($url, '/admin/')) {
            $url = substr($url, 7);
        }

        // Markdown-Dateireferenzen (*.md)
        if (str_contains($url, '.md')) {
            $clean = preg_replace('#^(\./|/)+#', '', $url);
            $clean = (string) $clean;
            if (str_starts_with($clean, 'docs/')) {
                $clean = substr($clean, 5);
            }

            // Sprachpräfix (z. B. "en/USER_MANUAL.md") abstreifen, damit ?doc= stets kanonisch bleibt (F-075)
            if (preg_match('#^([a-z]{2}(?:-[A-Z]{2})?)/(.+)$#', $clean, $locMatch) === 1
                && LocaleRegistry::isValidCode($locMatch[1])
                && $locMatch[1] !== LocaleRegistry::DEFAULT_FALLBACK_LOCALE
            ) {
                $clean = $locMatch[2];
            }

            // Relative Pfade inkl. mehrstufigem ../ sauber gegen $currentDoc auflösen
            if ($currentDoc !== null && str_contains($currentDoc, '/')) {
                $currentDir = dirname($currentDoc);
                if (str_starts_with($clean, '../')) {
                    $baseParts = explode('/', $currentDir);
                    $relParts  = explode('/', $clean);
                    foreach ($relParts as $seg) {
                        if ($seg === '' || $seg === '.') {
                            continue;
                        }
                        if ($seg === '..') {
                            array_pop($baseParts);
                        } else {
                            $baseParts[] = $seg;
                        }
                    }
                    $clean = implode('/', $baseParts);
                } elseif (
                    !str_starts_with($clean, $currentDir . '/')
                    && !str_starts_with($clean, 'features/')
                    && !str_starts_with($clean, 'modules/')
                    && !str_starts_with($clean, 'user_manual/')
                    && !\App\Services\DocumentationLocaleService::isRootDocument($clean)
                ) {
                    $clean = $currentDir . '/' . $clean;
                }
            } else {
                $clean = (string) preg_replace('#^(?:\.\./)+#', '', $clean);
            }

            if (str_starts_with($clean, 'docs/')) {
                $clean = substr($clean, 5);
            }
            if (preg_match('#^([a-z]{2}(?:-[A-Z]{2})?)/(.+)$#', $clean, $locMatch2) === 1
                && LocaleRegistry::isValidCode($locMatch2[1])
                && $locMatch2[1] !== LocaleRegistry::DEFAULT_FALLBACK_LOCALE
            ) {
                $clean = $locMatch2[2];
            }

            $clean = ltrim($clean, '/');
            return $docBasePath . '?doc=' . $clean . $hash;
        }

        // Schema-Prüfung zwingend ERST NACH Entfernung aller Pfad-/Host-Präfixe (/admin/, localhost:8080 etc.) wiederholen (SA-L05 inkl. \\ / %5c)
        $finalDecoded = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $finalSchemeCheck = preg_replace('/[\x00-\x20]+/', '', strtolower($finalDecoded)) ?? '';
        if (
            preg_match('/^(?:javascript|vbscript|data|file):/i', $finalSchemeCheck) === 1
            || str_starts_with($finalDecoded, '//')
            || str_starts_with($finalDecoded, '/\\')
            || str_starts_with($finalDecoded, '\\\\')
            || str_starts_with(strtolower($finalDecoded), '/%5c')
            || str_starts_with(strtolower($finalDecoded), '%5c%5c')
            || preg_match('#^/+[\\\\]#', $finalDecoded) === 1
        ) {
            return '#';
        }

        return $url . $hash;
    }

    /**
     * Erzeugt GitHub-kompatible Slugs für Überschriften-Anker.
     */
    public static function slugify(string $title): string
    {
        $clean = strip_tags($title);
        $clean = preg_replace('/`([^`]+)`/', '$1', $clean);
        $clean = preg_replace('/\*\*([^*]+)\*\*/', '$1', $clean);
        $clean = preg_replace('/\*([^*]+)\*/', '$1', $clean);
        $clean = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $clean);
        $lower = self::toLowerUtf8(trim($clean));
        // Behalte Buchstaben (inkl. Umlauten), Ziffern, Bindestriche, Unterstriche und Leerzeichen
        $noPunct = preg_replace('/[^\p{L}\p{N}\p{Pd}\s_]+/u', '', $lower);
        // Jedes Leerzeichen wird zu einem Bindestrich
        $slug = preg_replace('/\s/u', '-', (string) $noPunct);
        return trim((string) $slug, '-');
    }

    /**
     * Rendert mathematische Ausdrücke (LaTeX-Stil) sauber in HTML und lesbare Unicode-Symbole.
     */
    public static function renderMath(string $math, bool $isDisplay = false): string
    {
        $text = trim($math);

        // \text{...} -> ...
        $text = preg_replace('/\\\\text\{([^}]+)\}/u', '$1', $text) ?? $text;

        // Typische mathematische Operatoren und Symbole umwandeln
        $replacements = [
            '\\ge'         => '≥',
            '\\geq'        => '≥',
            '\\le'         => '≤',
            '\\leq'        => '≤',
            '\\rightarrow' => '→',
            '\\to'         => '→',
            '\\leftarrow'  => '←',
            '\\times'      => '×',
            '\\cdot'       => '·',
            '\\approx'     => '≈',
            '\\ne'         => '≠',
            '\\neq'        => '≠',
            '\\pm'         => '±',
            '\\dots'       => '…',
            '\\quad'       => '  ',
            '\\qquad'      => '    ',
        ];
        $text = strtr($text, $replacements);
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if ($isDisplay) {
            return '<div class="math-formula-card my-3 py-2 px-3 bg-light border rounded text-center shadow-sm">'
                . '<span class="math-formula" style="font-family:\'Cambria Math\', \'Latin Modern Math\', Georgia, serif; font-size:1.1rem; color:#1e40af; font-weight:600; letter-spacing:0.02em;">'
                . $escaped
                . '</span>'
                . '</div>';
        }

        return '<span class="math-inline" style="font-family:\'Cambria Math\', \'Latin Modern Math\', Georgia, serif; font-weight:600; color:#1e40af;">' . $escaped . '</span>';
    }

    /**
     * Konvertiert Text zuverlässig in Kleinbuchstaben inklusive UTF-8 Umlauten,
     * auch wenn mbstring in minimalistischen PHP-Umgebungen nicht geladen ist.
     */
    private static function toLowerUtf8(string $string): string
    {
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($string, 'UTF-8');
        }

        $map = [
            'Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü',
            'À' => 'à', 'Á' => 'á', 'Â' => 'â', 'Ã' => 'ã', 'Å' => 'å', 'Æ' => 'æ',
            'Ç' => 'ç', 'È' => 'è', 'É' => 'é', 'Ê' => 'ê', 'Ë' => 'ë',
            'Ì' => 'ì', 'Í' => 'í', 'Î' => 'î', 'Ï' => 'ï', 'Ð' => 'ð', 'Ñ' => 'ñ',
            'Ò' => 'ò', 'Ó' => 'ó', 'Ô' => 'ô', 'Õ' => 'õ', 'Ø' => 'ø',
            'Ù' => 'ù', 'Ú' => 'ú', 'Û' => 'û', 'Ý' => 'ý', 'Þ' => 'þ',
        ];
        return strtolower(strtr($string, $map));
    }

    /**
     * Parst nummerierte und unnummerierte Listen inklusive Schachtelung, Fortsetzungszeilen und Checklisten.
     */
    private static function parseLists(string $text): string
    {
        $lines = explode("\n", $text);
        $total = count($lines);
        $result = [];
        $i = 0;

        while ($i < $total) {
            $line = $lines[$i];

            if (self::isListItem($line)) {
                $listLines = [];
                while ($i < $total) {
                    $cur = $lines[$i];
                    if (self::isListItem($cur) || self::isListContinuation($cur)) {
                        $listLines[] = $cur;
                        $i++;
                    } elseif (trim($cur) === '' && ($i + 1 < $total) && (self::isListItem($lines[$i + 1]) || self::isListContinuation($lines[$i + 1]))) {
                        // Leere Zeile innerhalb einer lockeren Liste
                        $listLines[] = $cur;
                        $i++;
                    } else {
                        break;
                    }
                }

                $html = self::renderListHierarchy($listLines);
                $result[] = "\n\n" . $html . "\n\n";
            } else {
                $result[] = $line;
                $i++;
            }
        }

        return implode("\n", $result);
    }

    private static function isListItem(string $line): bool
    {
        return (bool) preg_match('/^[ \t]*([*\-+]|\d+\.)\s+\S.*/', $line);
    }

    private static function isListContinuation(string $line): bool
    {
        return (bool) preg_match('/^[ \t]{2,}\S.*/', $line);
    }

    /**
     * @param array<int, string> $lines
     */
    private static function renderListHierarchy(array $lines): string
    {
        while (!empty($lines) && trim(end($lines)) === '') {
            array_pop($lines);
        }

        if (empty($lines)) {
            return '';
        }

        $items = [];
        $lastIdx = -1;

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            if (preg_match('/^([ \t]*)([*\-+]|\d+\.)\s+(.*)$/', $line, $m)) {
                $indentSpaces = strlen(str_replace("\t", '    ', $m[1]));
                $marker = $m[2];
                $content = trim($m[3]);
                $type = preg_match('/^\d+\.$/', $marker) ? 'ol' : 'ul';

                $isTask = false;
                $isChecked = false;
                if (preg_match('/^\[([ xX])\]\s+(.*)$/', $content, $taskMatch)) {
                    $isTask = true;
                    $isChecked = strtolower($taskMatch[1]) === 'x';
                    $content = $taskMatch[2];
                }

                $items[] = [
                    'indent'    => $indentSpaces,
                    'type'      => $type,
                    'content'   => $content,
                    'isTask'    => $isTask,
                    'isChecked' => $isChecked,
                    'children'  => [],
                ];
                $lastIdx = count($items) - 1;
            } else {
                if ($lastIdx >= 0) {
                    $trimmed = trim($line);
                    if (preg_match('/^___CODEBLOCK_[a-f0-9]+_\d+___/', $trimmed) === 1) {
                        $items[$lastIdx]['content'] .= "\n" . $trimmed;
                    } else {
                        $items[$lastIdx]['content'] .= ' ' . $trimmed;
                    }
                }
            }
        }

        if (empty($items)) {
            return '';
        }

        $tree = self::buildTree($items);
        return self::renderTree($tree);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private static function buildTree(array $items): array
    {
        $root = [];
        $stack = [];

        foreach ($items as $item) {
            $itemIndent = (int) $item['indent'];

            while (!empty($stack)) {
                $top = end($stack);
                if ($top['indent'] >= $itemIndent) {
                    array_pop($stack);
                } else {
                    break;
                }
            }

            if (empty($stack)) {
                $root[] = $item;
                $idx = count($root) - 1;
                $stack[] = &$root[$idx];
            } else {
                $parent = &$stack[count($stack) - 1];
                $parent['children'][] = $item;
                $childIdx = count($parent['children']) - 1;
                $stack[] = &$parent['children'][$childIdx];
            }
            unset($parent);
        }

        return $root;
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     */
    private static function renderTree(array $nodes, int $depth = 0): string
    {
        if (empty($nodes)) {
            return '';
        }

        $groups = [];
        $currentGroup = [];
        $currentType = null;

        foreach ($nodes as $node) {
            $type = $node['type'] ?? 'ul';
            if ($currentType === null || $currentType === $type) {
                $currentGroup[] = $node;
                $currentType = $type;
            } else {
                $groups[] = ['type' => $currentType, 'nodes' => $currentGroup];
                $currentGroup = [$node];
                $currentType = $type;
            }
        }
        if (!empty($currentGroup)) {
            $groups[] = ['type' => $currentType, 'nodes' => $currentGroup];
        }

        $html = '';
        foreach ($groups as $group) {
            $type = $group['type'];
            $groupNodes = $group['nodes'];

            $hasTask = false;
            foreach ($groupNodes as $n) {
                if (!empty($n['isTask'])) {
                    $hasTask = true;
                    break;
                }
            }

            $classAttr = $depth === 0
                ? ' class="my-2' . ($hasTask ? ' task-list' : '') . '"'
                : ' class="my-1' . ($hasTask ? ' task-list' : '') . '"';

            $html .= "<{$type}{$classAttr}>\n";
            foreach ($groupNodes as $node) {
                $liClass = !empty($node['isTask']) ? ' class="task-list-item"' : '';
                $checkboxHtml = '';
                if (!empty($node['isTask'])) {
                    $checkedAttr = !empty($node['isChecked']) ? ' checked' : '';
                    $checkboxHtml = '<input type="checkbox" disabled class="task-list-checkbox"' . $checkedAttr . '> ';
                }

                $content = $checkboxHtml . $node['content'];
                $childrenHtml = '';
                if (!empty($node['children'])) {
                    $childrenHtml = "\n" . self::renderTree($node['children'], $depth + 1);
                }

                $html .= "<li{$liClass}>" . $content . $childrenHtml . "</li>\n";
            }
            $html .= "</{$type}>\n";
        }

        return trim($html);
    }
}
