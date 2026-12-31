<?php
declare(strict_types=1);

namespace App\Core;

use App\Exceptions\ValidationException;

/**
 * Strenger Zero-Dependency XML-AST-Allowlist-Sanitizer für hochgeladene SVG-Logos und -Favicons (F-116).
 *
 * Arbeitet ohne `ext-dom`/`ext-xml`-Zwang direkt als strikter XML-Parser + AST-Serializer:
 * - Lehnt Übergrößen, NUL-Bytes, DOCTYPE/ENTITY (XXE), CDATA, fremde Processing Instructions,
 *   unbekannte benannte Entitäten, Tiefen-DoS (> 64 Ebenen) und nicht wohlgeformtes XML ab.
 * - Erlaubt ausschließlich statische SVG-Geometrie-, Farbverlaufs- und Text-Elemente sowie eine
 *   strikte Attribut-Allowlist.
 * - Verwirft `<script>`, `<foreignObject>`, `<style>`, Animationen, `<a>`, Event-Handler (`on*`),
 *   externe URIs (`http`/`https`/`data`/`javascript`) samt vollständigem Teilbaum und serialisiert
 *   den bereinigten AST neu mit `ENT_XML1`-Escaping.
 */
final class SvgSanitizer
{
    public const MAX_SVG_BYTES  = 524_288; // 512 KB
    private const MAX_DEPTH     = 64;
    private const MAX_NODES     = 5_000;
    private const MAX_USE_ELEMENTS = 64;

    /** @var array<string, true> */
    private const ALLOWED_ELEMENTS = [
        'svg'            => true,
        'g'              => true,
        'defs'           => true,
        'title'          => true,
        'desc'           => true,
        'path'           => true,
        'circle'         => true,
        'ellipse'        => true,
        'rect'           => true,
        'line'           => true,
        'polyline'       => true,
        'polygon'        => true,
        'lineargradient' => true,
        'radialgradient' => true,
        'stop'           => true,
        'clippath'       => true,
        'mask'           => true,
        'symbol'         => true,
        'use'            => true,
        'text'           => true,
        'tspan'          => true,
    ];

    /** @var array<string, string> Kanonische Schreibweise (SVG ist case-sensitive) */
    private const CANONICAL_TAG_NAMES = [
        'lineargradient' => 'linearGradient',
        'radialgradient' => 'radialGradient',
        'clippath'       => 'clipPath',
    ];

    /** @var array<string, string> Kanonische Schreibweise für camelCase-SVG-Attribute */
    private const CANONICAL_ATTR_NAMES = [
        'viewbox'             => 'viewBox',
        'gradientunits'       => 'gradientUnits',
        'gradienttransform'   => 'gradientTransform',
        'spreadmethod'        => 'spreadMethod',
        'preserveaspectratio' => 'preserveAspectRatio',
    ];

    /** @var array<string, true> */
    private const ALLOWED_ATTRIBUTES = [
        'id'                  => true,
        'viewbox'             => true,
        'width'               => true,
        'height'              => true,
        'x'                   => true,
        'y'                   => true,
        'x1'                  => true,
        'y1'                  => true,
        'x2'                  => true,
        'y2'                  => true,
        'cx'                  => true,
        'cy'                  => true,
        'r'                   => true,
        'rx'                  => true,
        'ry'                  => true,
        'fx'                  => true,
        'fy'                  => true,
        'd'                   => true,
        'points'              => true,
        'fill'                => true,
        'fill-opacity'        => true,
        'fill-rule'           => true,
        'stroke'              => true,
        'stroke-width'        => true,
        'stroke-opacity'      => true,
        'stroke-linecap'      => true,
        'stroke-linejoin'     => true,
        'stroke-miterlimit'   => true,
        'stroke-dasharray'    => true,
        'stroke-dashoffset'   => true,
        'opacity'             => true,
        'transform'           => true,
        'gradientunits'       => true,
        'gradienttransform'   => true,
        'spreadmethod'        => true,
        'offset'              => true,
        'stop-color'          => true,
        'stop-opacity'        => true,
        'clip-path'           => true,
        'clip-rule'           => true,
        'mask'                => true,
        'preserveaspectratio' => true,
        'role'                => true,
        'aria-label'          => true,
        'aria-hidden'         => true,
        'focusable'           => true,
        'font-family'         => true,
        'font-size'           => true,
        'font-weight'         => true,
        'font-style'          => true,
        'letter-spacing'      => true,
        'text-anchor'         => true,
        'dominant-baseline'   => true,
        'dx'                  => true,
        'dy'                  => true,
        'xmlns'               => true,
        'xmlns:xlink'         => true,
        'href'                => true,
        'xlink:href'          => true,
    ];

    /**
     * Validiert und bereinigt eine SVG-Datei per striktem XML-AST & Allowlist-Serializer.
     *
     * @throws ValidationException
     */
    public static function sanitize(string $rawSvg, int $maxBytes = self::MAX_SVG_BYTES): string
    {
        if ($rawSvg === '' || strlen($rawSvg) > $maxBytes) {
            throw new ValidationException('Die SVG-Datei ist leer oder überschreitet das zulässige Größenlimit.');
        }

        if (str_contains($rawSvg, "\0")) {
            throw new ValidationException('Die SVG-Datei enthält unzulässige Steuerzeichen.');
        }

        // UTF-8-BOM entfernen
        if (str_starts_with($rawSvg, "\xEF\xBB\xBF")) {
            $rawSvg = substr($rawSvg, 3);
        }

        // XXE-, Entity-Expansion- und CDATA-Schutz vor dem Parsing
        if (preg_match('/<!(?:DOCTYPE|ENTITY|ELEMENT|ATTLIST)\b/i', $rawSvg) === 1) {
            throw new ValidationException('SVG-Dateien mit DOCTYPE- oder ENTITY-Deklarationen sind aus Sicherheitsgründen nicht erlaubt.');
        }
        if (stripos($rawSvg, '<![CDATA[') !== false) {
            throw new ValidationException('SVG-Dateien mit CDATA-Abschnitten sind aus Sicherheitsgründen nicht erlaubt.');
        }

        $xml = trim($rawSvg);
        // Optionale führende XML-Deklaration entfernen
        if (preg_match('/^\<\?xml\b[^>]*\?\>\s*/i', $xml, $declMatch) === 1) {
            $xml = substr($xml, strlen($declMatch[0]));
        }

        // Weitere Processing Instructions (z. B. <?xml-stylesheet ... ? >) ablehnen
        if (str_contains($xml, '<?')) {
            throw new ValidationException('SVG-Dateien mit XML-Verarbeitungsanweisungen sind nicht erlaubt.');
        }

        // XML-Kommentare entfernen (ungeschlossene Kommentare ablehnen)
        $xml = self::stripXmlComments($xml);
        $xml = trim($xml);

        $root = self::parseXmlTree($xml);
        if (strtolower(self::localName($root['tag'])) !== 'svg') {
            throw new ValidationException('Die hochgeladene Datei besitzt kein gültiges <svg>-Wurzelelement.');
        }

        $useCount = 0;
        $sanitizedRoot = self::sanitizeElement($root, $useCount);
        if ($sanitizedRoot === null) {
            throw new ValidationException('Die hochgeladene SVG-Datei enthält keine gültigen SVG-Elemente.');
        }

        if (!isset($sanitizedRoot['attrs']['xmlns'])) {
            $sanitizedRoot['attrs'] = ['xmlns' => 'http://www.w3.org/2000/svg'] + $sanitizedRoot['attrs'];
        }

        $serialized = self::serializeElement($sanitizedRoot);
        if (trim($serialized) === '') {
            throw new ValidationException('Die bereinigte SVG-Datei konnte nicht serialisiert werden.');
        }

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $serialized . "\n";
    }

    private static function stripXmlComments(string $xml): string
    {
        $pos = 0;
        $out = '';
        while (($start = strpos($xml, '<!--', $pos)) !== false) {
            $out .= substr($xml, $pos, $start - $pos);
            $end = strpos($xml, '-->', $start + 4);
            if ($end === false) {
                throw new ValidationException('Die SVG-Datei enthält einen ungeschlossenen XML-Kommentar.');
            }
            $pos = $end + 3;
        }
        return $out . substr($xml, $pos);
    }

    /**
     * Parst wohlgeformtes XML streng in einen einfachen AST (ohne externe Erweiterungen).
     *
     * @return array{tag: string, attrs: array<string, string>, children: list<array<string, mixed>>}
     */
    private static function parseXmlTree(string $xml): array
    {
        $len   = strlen($xml);
        $pos   = 0;
        $stack = [];
        $roots = [];
        $nodes = 0;

        while ($pos < $len) {
            $lt = strpos($xml, '<', $pos);
            if ($lt === false) {
                $trailing = trim(substr($xml, $pos));
                if ($trailing !== '') {
                    throw new ValidationException('Die SVG-Datei enthält ungültigen Text außerhalb des Wurzelelements.');
                }
                break;
            }

            if ($lt > $pos) {
                $rawText = substr($xml, $pos, $lt - $pos);
                if ($stack === []) {
                    if (trim($rawText) !== '') {
                        throw new ValidationException('Die SVG-Datei enthält ungültigen Text vor dem Wurzelelement.');
                    }
                } else {
                    $decodedText = self::decodeSafeXmlEntities($rawText);
                    $stack[count($stack) - 1]['children'][] = ['type' => 'text', 'text' => $decodedText];
                }
            }

            // Schließendes Tag </name>
            if ($lt + 1 < $len && $xml[$lt + 1] === '/') {
                $gt = strpos($xml, '>', $lt + 2);
                if ($gt === false) {
                    throw new ValidationException('Die SVG-Datei enthält ein ungeschlossenes End-Tag.');
                }
                $closeName = trim(substr($xml, $lt + 2, $gt - ($lt + 2)));
                if ($stack === []) {
                    throw new ValidationException('Die SVG-Datei enthält ein unerwartetes schließendes Tag.');
                }
                $openNode = array_pop($stack);
                if ($openNode['tag'] !== $closeName) {
                    throw new ValidationException('Die SVG-Datei ist nicht wohlgeformt (Tag-Reihenfolge fehlerhaft).');
                }
                if ($stack === []) {
                    $roots[] = $openNode;
                } else {
                    $stack[count($stack) - 1]['children'][] = $openNode;
                }
                $pos = $gt + 1;
                continue;
            }

            // Öffnendes oder selbstschließendes Tag <name ...>
            [$tagName, $attrs, $selfClosing, $nextPos] = self::parseOpenTag($xml, $lt);
            $nodes++;
            if ($nodes > self::MAX_NODES) {
                throw new ValidationException('Die SVG-Datei überschreitet die maximal zulässige Elementanzahl.');
            }

            $node = [
                'type'     => 'element',
                'tag'      => $tagName,
                'attrs'    => $attrs,
                'children' => [],
            ];

            if ($selfClosing) {
                if ($stack === []) {
                    $roots[] = $node;
                } else {
                    $stack[count($stack) - 1]['children'][] = $node;
                }
            } else {
                if (count($stack) >= self::MAX_DEPTH) {
                    throw new ValidationException('Die SVG-Datei überschreitet die maximal zulässige Verschachtelungstiefe.');
                }
                $stack[] = $node;
            }

            $pos = $nextPos;
        }

        if ($stack !== [] || count($roots) !== 1) {
            throw new ValidationException('Die hochgeladene SVG-Datei ist kein wohlgeformtes XML-Dokument.');
        }

        return $roots[0];
    }

    /**
     * @return array{0: string, 1: array<string, string>, 2: bool, 3: int}
     */
    private static function parseOpenTag(string $xml, int $lt): array
    {
        $len = strlen($xml);
        $i   = $lt + 1;

        if (!preg_match('/\G([a-zA-Z_][a-zA-Z0-9_.:-]*)/', $xml, $nameMatch, 0, $i)) {
            throw new ValidationException('Die SVG-Datei enthält einen ungültigen Elementnamen.');
        }
        $tagName = $nameMatch[1];
        $i += strlen($tagName);

        $attrs       = [];
        $selfClosing = false;

        while ($i < $len) {
            // Whitespace überspringen
            while ($i < $len && ($xml[$i] === ' ' || $xml[$i] === "\t" || $xml[$i] === "\n" || $xml[$i] === "\r")) {
                $i++;
            }
            if ($i >= $len) {
                throw new ValidationException('Die SVG-Datei enthält ein ungeschlossenes Tag.');
            }
            if ($xml[$i] === '>') {
                return [$tagName, $attrs, false, $i + 1];
            }
            if ($xml[$i] === '/' && $i + 1 < $len && $xml[$i + 1] === '>') {
                return [$tagName, $attrs, true, $i + 2];
            }

            // Attributname lesen
            if (!preg_match('/\G([a-zA-Z_][a-zA-Z0-9_.:-]*)/', $xml, $attrMatch, 0, $i)) {
                throw new ValidationException('Die SVG-Datei enthält ein fehlerhaftes Attribut.');
            }
            $attrName = $attrMatch[1];
            $i += strlen($attrName);

            while ($i < $len && ($xml[$i] === ' ' || $xml[$i] === "\t" || $xml[$i] === "\n" || $xml[$i] === "\r")) {
                $i++;
            }
            if ($i >= $len || $xml[$i] !== '=') {
                throw new ValidationException('Die SVG-Datei enthält ein Attribut ohne gültigen Wert.');
            }
            $i++;
            while ($i < $len && ($xml[$i] === ' ' || $xml[$i] === "\t" || $xml[$i] === "\n" || $xml[$i] === "\r")) {
                $i++;
            }
            if ($i >= $len) {
                throw new ValidationException('Die SVG-Datei enthält ein abgebrochenes Attribut.');
            }

            $quote = $xml[$i];
            if ($quote !== '"' && $quote !== "'") {
                // Unquoted HTML-artige Attribute in nicht-erlaubten Unterbäumen (z. B. foreignObject) tolerieren und bis Whitespace/> lesen
                $valStart = $i;
                while ($i < $len && $xml[$i] !== ' ' && $xml[$i] !== "\t" && $xml[$i] !== "\n" && $xml[$i] !== "\r" && $xml[$i] !== '>' && $xml[$i] !== '/') {
                    $i++;
                }
                $rawVal = substr($xml, $valStart, $i - $valStart);
                $attrs[$attrName] = self::decodeSafeXmlEntities($rawVal);
                continue;
            }

            $i++;
            $closeQuote = strpos($xml, $quote, $i);
            if ($closeQuote === false) {
                throw new ValidationException('Die SVG-Datei enthält ein ungeschlossenes Attribut-Anführungszeichen.');
            }
            $rawVal = substr($xml, $i, $closeQuote - $i);
            $attrs[$attrName] = self::decodeSafeXmlEntities($rawVal);
            $i = $closeQuote + 1;
        }

        throw new ValidationException('Die SVG-Datei enthält ein ungeschlossenes Tag.');
    }

    private static function decodeSafeXmlEntities(string $value): string
    {
        if (!str_contains($value, '&')) {
            return $value;
        }

        return (string) preg_replace_callback('/&(#x[0-9a-fA-F]+|#[0-9]+|[a-zA-Z]+);/', static function (array $m): string {
            $ent = $m[1];
            return match ($ent) {
                'amp'  => '&',
                'lt'   => '<',
                'gt'   => '>',
                'quot' => '"',
                'apos' => "'",
                default => self::decodeNumericEntityOrReject($ent),
            };
        }, $value);
    }

    private static function decodeNumericEntityOrReject(string $entity): string
    {
        if (str_starts_with($entity, '#x') || str_starts_with($entity, '#X')) {
            $cp = (int) hexdec(substr($entity, 2));
        } elseif (str_starts_with($entity, '#')) {
            $cp = (int) substr($entity, 1);
        } else {
            throw new ValidationException('Die SVG-Datei enthält eine unzulässige benannte XML-Entität.');
        }

        if ($cp < 0x20 && $cp !== 0x09 && $cp !== 0x0A && $cp !== 0x0D) {
            throw new ValidationException('Die SVG-Datei enthält ein unzulässiges Steuerzeichen.');
        }
        if ($cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF)) {
            throw new ValidationException('Die SVG-Datei enthält einen ungültigen Unicode-Codepunkt.');
        }

        return html_entity_decode('&#' . $cp . ';', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param array<string, mixed> $node
     * @return array{tag: string, attrs: array<string, string>, children: list<array<string, mixed>>}|null
     */
    private static function sanitizeElement(array $node, int &$useCount = 0): ?array
    {
        $localLower = strtolower(self::localName((string) $node['tag']));
        if (!isset(self::ALLOWED_ELEMENTS[$localLower])) {
            return null;
        }

        if ($localLower === 'use') {
            $useCount++;
            if ($useCount > self::MAX_USE_ELEMENTS) {
                throw new ValidationException('Die SVG-Datei überschreitet die maximal zulässige Anzahl an <use>-Referenzen.');
            }
        }

        $canonicalTag = self::CANONICAL_TAG_NAMES[$localLower] ?? $localLower;
        $cleanAttrs   = [];

        foreach ((array) ($node['attrs'] ?? []) as $rawAttrName => $rawAttrVal) {
            $attrNameLower = strtolower((string) $rawAttrName);
            $localAttrLower = strtolower(self::localName($attrNameLower));

            if (str_starts_with($attrNameLower, 'on') || str_starts_with($localAttrLower, 'on')) {
                continue;
            }
            // SA-AUD-M04: Nur exakte Schlüssel aus ALLOWED_ATTRIBUTES zulassen (blockiert fremde Namespace-Präfixe wie xmlns:x / x:href)
            if (!isset(self::ALLOWED_ATTRIBUTES[$attrNameLower])) {
                continue;
            }

            $trimmedVal = trim((string) $rawAttrVal);
            if (!self::isSafeAttributeValue($attrNameLower, $trimmedVal)) {
                continue;
            }

            $outAttrName = self::CANONICAL_ATTR_NAMES[$attrNameLower] ?? $attrNameLower;
            $cleanAttrs[$outAttrName] = $trimmedVal;
        }

        $allowTextChildren = in_array($localLower, ['title', 'desc', 'text', 'tspan'], true);
        $cleanChildren = [];

        foreach ((array) ($node['children'] ?? []) as $child) {
            if (($child['type'] ?? '') === 'text') {
                if ($allowTextChildren) {
                    $text = (string) ($child['text'] ?? '');
                    if ($text !== '') {
                        $cleanChildren[] = ['type' => 'text', 'text' => $text];
                    }
                }
                continue;
            }

            $sanitizedChild = self::sanitizeElement($child, $useCount);
            if ($sanitizedChild !== null) {
                $cleanChildren[] = ['type' => 'element'] + $sanitizedChild;
            }
        }

        return [
            'tag'      => $canonicalTag,
            'attrs'    => $cleanAttrs,
            'children' => $cleanChildren,
        ];
    }

    /**
     * @param array<string, mixed> $node
     */
    private static function serializeElement(array $node): string
    {
        $tag = (string) $node['tag'];
        $attrParts = [];
        foreach ((array) ($node['attrs'] ?? []) as $name => $val) {
            $escaped = htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $attrParts[] = $name . '="' . $escaped . '"';
        }
        $attrSql = $attrParts !== [] ? ' ' . implode(' ', $attrParts) : '';

        $children = (array) ($node['children'] ?? []);
        if ($children === []) {
            return "<{$tag}{$attrSql}/>";
        }

        $inner = '';
        foreach ($children as $child) {
            if (($child['type'] ?? '') === 'text') {
                $inner .= htmlspecialchars((string) ($child['text'] ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            } else {
                $inner .= self::serializeElement($child);
            }
        }

        return "<{$tag}{$attrSql}>{$inner}</{$tag}>";
    }

    private static function localName(string $qName): string
    {
        $colon = strpos($qName, ':');
        return $colon === false ? $qName : substr($qName, $colon + 1);
    }

    private static function isSafeAttributeValue(string $attrNameLower, string $value): bool
    {
        if ($value === '') {
            return true;
        }

        $compactLower = preg_replace('/\s+/', '', strtolower($value)) ?? '';

        if (
            str_contains($compactLower, 'javascript:')
            || str_contains($compactLower, 'vbscript:')
            || str_contains($compactLower, 'data:')
            || str_contains($compactLower, 'expression(')
            || str_contains($compactLower, '@import')
        ) {
            return false;
        }

        $localAttrLower = strtolower(self::localName($attrNameLower));
        if ($attrNameLower === 'href' || $attrNameLower === 'xlink:href' || $localAttrLower === 'href') {
            return (bool) preg_match('/^#[a-zA-Z0-9._:-]+$/', $value);
        }

        if ($attrNameLower === 'xmlns' || str_starts_with($attrNameLower, 'xmlns:')) {
            if ($attrNameLower !== 'xmlns' && $attrNameLower !== 'xmlns:xlink') {
                return false;
            }
            return in_array($value, [
                'http://www.w3.org/2000/svg',
                'http://www.w3.org/1999/xlink',
            ], true);
        }

        if (in_array($attrNameLower, ['fill', 'stroke', 'clip-path', 'mask'], true)) {
            if (preg_match('/url\s*\(/i', $value) === 1) {
                return (bool) preg_match('/^url\(\s*#[a-zA-Z0-9._:-]+\s*\)$/i', $value);
            }
        } elseif (preg_match('/url\s*\(/i', $value) === 1) {
            return false;
        }

        return true;
    }
}
