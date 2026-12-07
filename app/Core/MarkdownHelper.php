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
                $codeBlocks[$key] = NativeDiagramRenderer::render($matches[2]);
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

        // 4.2 Gefährliche Roh-HTML-Tags und Inline-Event-Handler vor weiterer Verarbeitung neutralisieren (XSS-Schutz)
        $text = self::sanitizeRawHtml($text);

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

        // 16. Code-Blöcke & Mermaid wieder einsetzen
        foreach ($codeBlocks as $key => $html) {
            $text = str_replace($key, $html, $text);
        }

        return $text;
    }

    /**
     * Entfernt gefährliche HTML-Tags und Inline-Event-Handler aus Markdown-Text über mehrere Pässe
     * und einen quote-bewussten Tag-/Attribut-Sanitizer (Schutz gegen verschachtelte Tags, gequotetes '>' und Slash-Separatoren).
     */
    private static function sanitizeRawHtml(string $text): string
    {
        $dangerousPairPattern = '#<\s*(script|style|iframe|object|embed|svg|math|form|applet|frameset)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?</\s*\1\s*>#is';
        $dangerousSinglePattern = '#</?\s*(script|style|iframe|object|embed|svg|math|form|input|button|textarea|select|meta|link|base|applet|frame|frameset)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#is';

        for ($pass = 0; $pass < 5; $pass++) {
            $prev = $text;
            $text = preg_replace($dangerousPairPattern, '', $text) ?? $text;
            $text = preg_replace($dangerousSinglePattern, '', $text) ?? $text;
            if ($text === $prev) {
                break;
            }
        }

        // Alle verbliebenen HTML-Tags strikt per Allowlist und quote-bewusstem Attribut-Parser bereinigen
        $text = preg_replace_callback('#</?[a-zA-Z][a-zA-Z0-9-]*(?:\s|/)(?:[^>"\']|"[^"]*"|\'[^\']*\')*>|</?[a-zA-Z][a-zA-Z0-9-]*\s*/?>#', static function (array $m): string {
            return self::sanitizeHtmlTag($m[0]);
        }, $text) ?? $text;

        return $text;
    }

    private static function sanitizeHtmlTag(string $tagFragment, ?string $docBasePath = null, ?string $currentDoc = null): string
    {
        if (preg_match('#^<\s*(/?)\s*([a-zA-Z][a-zA-Z0-9-]*)(.*?)(/?)\s*>$#s', $tagFragment, $m) !== 1) {
            return htmlspecialchars($tagFragment, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $isClosing = $m[1] === '/';
        $tagName = strtolower($m[2]);
        $attrPart = $m[3];
        $selfClose = $m[4] === '/' ? ' /' : '';

        $allowedTags = [
            'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'code', 'pre',
            'blockquote', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'a', 'img', 'span',
            'div', 'details', 'summary', 'sup', 'sub', 'kbd', 'mark',
        ];
        if (!in_array($tagName, $allowedTags, true)) {
            return '';
        }
        if ($isClosing) {
            return "</{$tagName}>";
        }

        $allowedAttrs = [
            'href', 'src', 'alt', 'title', 'class', 'id', 'colspan', 'rowspan',
            'align', 'width', 'height', 'open', 'target', 'rel', 'data-section',
        ];

        $attrsOut = [];
        // Attribute mit Leerzeichen oder '/' als Trenner erkennen (z. B. <img/src=x/onerror=...>)
        if (preg_match_all('#(?:^|[\s/]+)([a-zA-Z][a-zA-Z0-9:-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s/>]+)))?#', $attrPart, $attrMatches, PREG_SET_ORDER)) {
            foreach ($attrMatches as $am) {
                $attrName = strtolower($am[1]);
                if (str_starts_with($attrName, 'on') || !in_array($attrName, $allowedAttrs, true)) {
                    continue;
                }
                $rawVal = $am[2] !== '' ? $am[2] : ($am[3] !== '' ? $am[3] : ($am[4] ?? ''));

                if ($attrName === 'href' || $attrName === 'src') {
                    if ($attrName === 'href' && $docBasePath !== null) {
                        $safeVal = self::normalizeDocLink($rawVal, $docBasePath, $currentDoc);
                    } else {
                        $safeVal = self::sanitizeUrlAttribute($rawVal);
                    }
                    $attrsOut[$attrName] = htmlspecialchars($safeVal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                } elseif ($attrName === 'target') {
                    $cleanTarget = strtolower(trim($rawVal));
                    if (in_array($cleanTarget, ['_blank', '_self'], true)) {
                        $attrsOut['target'] = $cleanTarget;
                        if ($cleanTarget === '_blank') {
                            $attrsOut['rel'] = 'noopener noreferrer';
                        }
                    }
                } else {
                    $attrsOut[$attrName] = htmlspecialchars($rawVal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                }
            }
        }

        $renderedAttrs = '';
        foreach ($attrsOut as $k => $v) {
            $renderedAttrs .= ($k === 'open' && $v === '') ? ' open' : " {$k}=\"{$v}\"";
        }

        return "<{$tagName}{$renderedAttrs}{$selfClose}>";
    }

    private static function sanitizeUrlAttribute(string $rawUrl): string
    {
        $decoded = trim(html_entity_decode($rawUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $schemeCheck = preg_replace('/[\x00-\x20]+/', '', strtolower($decoded)) ?? '';
        if (preg_match('/^(?:javascript|vbscript|data|file):/i', $schemeCheck) === 1) {
            return '#';
        }
        return $decoded === '' ? '#' : $decoded;
    }

    /**
     * Wandelt alle internen Dokumentations- und Markdown-Hyperlinks einheitlich in
     * das Format {$docBasePath}?doc=<relativer_pfad>#<anker> um.
     * Verhindert fehlerhafte Pfade wie /admin/hardening.md oder veraltete Routen.
     */
    public static function normalizeDocLink(string $url, string $docBasePath = '/documentation/admin', ?string $currentDoc = null): string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $normalizedForScheme = preg_replace('/[\x00-\x20]+/', '', strtolower($url)) ?? '';
        if (preg_match('/^(?:javascript|vbscript|data|file):/i', $normalizedForScheme)) {
            return '#';
        }
        if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, 'mailto:')) {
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

        // Schema-Prüfung zwingend ERST NACH Entfernung aller Pfad-/Host-Präfixe (/admin/, localhost:8080 etc.) wiederholen
        $finalSchemeCheck = preg_replace('/[\x00-\x20]+/', '', strtolower(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? '';
        if (preg_match('/^(?:javascript|vbscript|data|file):/i', $finalSchemeCheck) === 1 || str_starts_with($url, '//')) {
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
