<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Natives, server- und buildseitiges Rendering von Mermaid-Diagrammen in responsive Vektor-SVGs (F-131).
 *
 * Architektur & Invarianten:
 * - Zero-Dependency & Offline-First: Keine externen CDNs, kein Mermaid.js, kein Node.js.
 * - Dynamisches Parsing & Layout für `flowchart`/`graph` (LR/RL/TD/TB/BT inkl. `subgraph`-Bändern),
 *   `stateDiagram`/`stateDiagram-v2` (inkl. Verzweigungen, Abkürzungs-/Rücksprungbögen & Übergangslegende)
 *   sowie `sequenceDiagram` (inkl. verschachtelter `alt`/`else`/`opt`/`loop`-Blöcke und `Note`).
 * - Theme- & Dark-Mode-fähig über CSS-Custom-Properties (`--nd-*`) mit Inline-Fallback-Farben.
 * - XSS-sicher: Alle geparsten Texte werden über `htmlspecialchars()` escaped; es entstehen weder
 *   `<script>`-Tags noch Event-Handler oder `<foreignObject>`.
 * - Kompaktes HTML ohne innere Leerzeilen, damit sowohl `MarkdownHelper` als auch Python-Markdown/MkDocs
 *   (`serviceanker.org`) jeden Diagrammblock unverändert als HTML-Block einbetten.
 */
final class NativeDiagramRenderer
{
    private const MAX_LINES = 500;
    private const MAX_NODES = 120;
    private const MAX_EDGES = 260;

    private static int $instanceCounter = 0;

    /**
     * Fallback-Übersetzungen für den isolierten Einsatz ohne vorinitialisierte LocaleRegistry.
     *
     * @var array<string, array<string, string>>
     */
    private const FALLBACK_LABELS = [
        'de' => [
            'diagram_badge_svg'       => 'Natives Vektor-SVG',
            'diagram_badge_source'    => 'Quellcode',
            'diagram_title_state'     => 'Zustandsdiagramm (Lebenszyklus)',
            'diagram_title_flowchart' => 'Architektur- & Ablaufdiagramm',
            'diagram_title_sequence'  => 'ITIL Sequenzdiagramm (Interaktionsmuster)',
            'diagram_title_generic'   => 'ITIL-Diagramm',
            'diagram_start'           => 'Start',
            'diagram_end'             => 'Ende',
            'diagram_transitions'     => 'Übergänge',
        ],
        'en' => [
            'diagram_badge_svg'       => 'Native Vector SVG',
            'diagram_badge_source'    => 'Source Code',
            'diagram_title_state'     => 'State Diagram (Lifecycle)',
            'diagram_title_flowchart' => 'Architecture & Flow Diagram',
            'diagram_title_sequence'  => 'ITIL Sequence Diagram (Interaction Flow)',
            'diagram_title_generic'   => 'ITIL Diagram',
            'diagram_start'           => 'Start',
            'diagram_end'             => 'End',
            'diagram_transitions'     => 'Transitions',
        ],
    ];

    /**
     * Wandelt Mermaid-Quellcode serverseitig in ein responsives, lokalisiertes Inline-SVG um.
     */
    public static function render(string $code, ?string $locale = null): string
    {
        $trimmed = trim(str_replace(["\r\n", "\r"], "\n", $code));
        if ($trimmed === '') {
            return self::renderGenericDiagram($trimmed, $locale);
        }

        if (preg_match('/^stateDiagram(?:-v2)?\b/i', $trimmed) === 1) {
            return self::renderStateDiagram($trimmed, $locale);
        }

        if (preg_match('/^(?:flowchart|graph)\b/i', $trimmed) === 1) {
            return self::renderFlowchartDiagram($trimmed, $locale);
        }

        if (preg_match('/^sequenceDiagram\b/i', $trimmed) === 1) {
            return self::renderSequenceDiagram($trimmed, $locale);
        }

        return self::renderGenericDiagram($trimmed, $locale);
    }

    /**
     * Rückwärtskompatibler Alias für `renderFlowchartDiagram()`.
     */
    public static function renderArchitectureDiagram(string $code, ?string $locale = null): string
    {
        return self::renderFlowchartDiagram($code, $locale);
    }

    // =========================================================================
    // 1. FLOWCHART / GRAPH (dynamischer Parser, Subgraph-Bänder & Layered Layout)
    // =========================================================================

    /**
     * Rendert Mermaid `flowchart`/`graph`-Diagramme (LR, RL, TD/TB, BT, Subgraphs) als natives SVG.
     */
    public static function renderFlowchartDiagram(string $code, ?string $locale = null): string
    {
        $parsed = self::parseFlowchart($code);
        if (empty($parsed['nodes'])) {
            return self::renderGenericDiagram($code, $locale);
        }

        $uid = self::nextSvgId($code, $locale);
        $hasSubgraphs = false;
        foreach ($parsed['subgraphs'] as $sg) {
            if (!empty($sg['nodes'])) {
                $hasSubgraphs = true;
                break;
            }
        }

        $layout = $hasSubgraphs
            ? self::layoutFlowchartWithSubgraphs($parsed)
            : self::layoutFlowchartLayered($parsed);

        $svgWidth = (int) $layout['width'];
        $svgHeight = (int) $layout['height'];

        $defs = '<defs>'
            . '<marker id="' . $uid . '_arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">'
            . '<path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-edge, #64748b)"/>'
            . '</marker>'
            . '<marker id="' . $uid . '_arrow_accent" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">'
            . '<path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-edge-accent, #2563eb)"/>'
            . '</marker>'
            . '<marker id="' . $uid . '_arrow_back" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">'
            . '<path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-warning-border, #d97706)"/>'
            . '</marker>'
            . '<filter id="' . $uid . '_shadow" x="-4%" y="-4%" width="108%" height="112%">'
            . '<feDropShadow dx="0" dy="1.5" stdDeviation="2" flood-color="#0f172a" flood-opacity="0.07"/>'
            . '</filter>'
            . '</defs>';

        $svgParts = [];

        // 1. Subgraph-Container
        foreach ($layout['subgraphBoxes'] as $sgBox) {
            $tone = self::subgraphTone((int) $sgBox['index']);
            $sx = self::fmt($sgBox['x']);
            $sy = self::fmt($sgBox['y']);
            $sw = self::fmt($sgBox['w']);
            $sh = self::fmt($sgBox['h']);
            $titleX = self::fmt($sgBox['x'] + 16);
            $titleY = self::fmt($sgBox['y'] + 22);
            $svgParts[] = '<g class="nd-subgraph">'
                . '<rect x="' . $sx . '" y="' . $sy . '" width="' . $sw . '" height="' . $sh . '" rx="10"'
                . ' fill="' . $tone['bg'] . '" stroke="' . $tone['border'] . '" stroke-width="1.4"/>'
                . '<text x="' . $titleX . '" y="' . $titleY . '" font-size="11.5" font-weight="700" fill="' . $tone['title'] . '">'
                . self::esc((string) $sgBox['title']) . '</text>'
                . '</g>';
        }

        // 2. Kanten (vor den Knoten, damit Pfeilspitzen sauber an Boxrändern ansetzen)
        $edgeLabelsSvg = [];
        $placedLabelRects = [];
        foreach ($layout['edges'] as $edge) {
            $strokeColor = $edge['isBack']
                ? 'var(--nd-warning-border, #d97706)'
                : ($edge['isAccent'] ? 'var(--nd-edge-accent, #2563eb)' : 'var(--nd-edge, #64748b)');
            $markerRef = $edge['isBack']
                ? 'url(#' . $uid . '_arrow_back)'
                : ($edge['isAccent'] ? 'url(#' . $uid . '_arrow_accent)' : 'url(#' . $uid . '_arrow)');

            $strokeWidth = $edge['style'] === 'bold' ? '2.4' : '1.75';
            $dashAttr = ($edge['style'] === 'dashed' || $edge['isBack']) ? ' stroke-dasharray="5 3"' : '';
            $markerEndAttr = $edge['hasEndArrow'] ? ' marker-end="' . $markerRef . '"' : '';
            $markerStartAttr = $edge['hasStartArrow'] ? ' marker-start="' . $markerRef . '"' : '';

            $svgParts[] = '<path d="' . $edge['path'] . '" fill="none" stroke="' . $strokeColor . '"'
                . ' stroke-width="' . $strokeWidth . '"' . $dashAttr . $markerStartAttr . $markerEndAttr . '/>';

            if ($edge['labelLines'] !== []) {
                $lblW = (float) $edge['labelW'];
                $lblH = (float) $edge['labelH'];
                $lx = (float) $edge['labelX'];
                $ly = (float) $edge['labelY'];

                // Leichtes Ausweichen bei kollidierenden Kanten-Pills
                [$lx, $ly] = self::nudgeLabelPosition($lx, $ly, $lblW, $lblH, $placedLabelRects, $svgWidth, $svgHeight);
                $placedLabelRects[] = ['x' => $lx - $lblW / 2, 'y' => $ly - $lblH / 2, 'w' => $lblW, 'h' => $lblH];

                $rectX = self::fmt($lx - ($lblW / 2));
                $rectY = self::fmt($ly - ($lblH / 2));
                $pill = '<g class="nd-edge-label">'
                    . '<rect x="' . $rectX . '" y="' . $rectY . '" width="' . self::fmt($lblW) . '" height="' . self::fmt($lblH) . '" rx="4"'
                    . ' fill="var(--nd-pill-bg, #ffffff)" stroke="var(--nd-pill-border, #cbd5e1)" stroke-width="0.9"/>';
                $lineCount = count($edge['labelLines']);
                $startY = $ly - (($lineCount - 1) * 12) / 2 + 3.3;
                foreach ($edge['labelLines'] as $lIdx => $lText) {
                    $pill .= '<text x="' . self::fmt($lx) . '" y="' . self::fmt($startY + ($lIdx * 12)) . '"'
                        . ' text-anchor="middle" font-size="9.5" font-weight="600" fill="var(--nd-text-secondary, #334155)">'
                        . self::esc($lText) . '</text>';
                }
                $pill .= '</g>';
                $edgeLabelsSvg[] = $pill;
            }
        }

        // 3. Knoten
        foreach ($layout['nodeBoxes'] as $box) {
            $svgParts[] = self::renderFlowchartNodeSvg($box, $uid);
        }

        // 4. Kantenlabels über Kanten/Knoten-Rändern für maximale Lesbarkeit
        foreach ($edgeLabelsSvg as $lblSvg) {
            $svgParts[] = $lblSvg;
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" class="native-diagram-svg"'
            . ' viewBox="0 0 ' . $svgWidth . ' ' . $svgHeight . '"'
            . ' role="img" aria-label="' . self::esc(self::label('diagram_title_flowchart', $locale)) . '"'
            . ' style="max-width:' . $svgWidth . 'px;">'
            . $defs
            . implode('', $svgParts)
            . '</svg>';

        return self::wrapCard(
            'layers',
            self::label('diagram_title_flowchart', $locale),
            self::label('diagram_badge_svg', $locale),
            $svg,
            '',
            false
        );
    }

    /**
     * Parst Mermaid `flowchart` / `graph`-Syntax (Subgraphs, Knotenformen, Kanten & Labels).
     *
     * @return array{
     *   direction: string,
     *   nodes: array<string, array{id: string, label: string, shape: string, subgraph: ?string, order: int}>,
     *   subgraphs: array<string, array{id: string, title: string, nodes: list<string>, order: int}>,
     *   edges: list<array{from: string, to: string, label: string, style: string, bidirectional: bool, undirected: bool}>
     * }
     */
    private static function parseFlowchart(string $code): array
    {
        $rawLines = array_slice(explode("\n", trim($code)), 0, self::MAX_LINES);
        $direction = 'TD';
        $nodes = [];
        $subgraphs = [];
        $edges = [];
        $sgStack = [];
        $sgAutoCounter = 0;
        $nodeOrder = 0;
        $headerParsed = false;

        foreach ($rawLines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '%%')) {
                continue;
            }

            if (!$headerParsed && preg_match('/^(?:flowchart|graph)(?:\s+(LR|RL|TD|TB|BT))?\s*;?$/i', $line, $hm) === 1) {
                $dir = strtoupper($hm[1] ?? 'TD');
                $direction = $dir === 'TB' ? 'TD' : $dir;
                $headerParsed = true;
                continue;
            }
            $headerParsed = true;

            // Direktiven & Styling-Anweisungen ignorieren
            if (preg_match('/^(?:direction|style|classDef|class|click|linkStyle)\b/i', $line) === 1) {
                continue;
            }

            // Subgraph-Beginn
            if (preg_match('/^subgraph\s+(.+)$/i', $line, $sgm) === 1) {
                $sgRaw = trim($sgm[1]);
                $sgId = '';
                $sgTitle = '';

                if (preg_match('/^([a-zA-Z0-9_-]+)\s*\[\s*"([^"]+)"\s*\]$/', $sgRaw, $mIdQ) === 1) {
                    $sgId = $mIdQ[1];
                    $sgTitle = $mIdQ[2];
                } elseif (preg_match('/^([a-zA-Z0-9_-]+)\s*\[\s*([^\]]+)\s*\]$/', $sgRaw, $mIdB) === 1) {
                    $sgId = $mIdB[1];
                    $sgTitle = trim($mIdB[2], '"\' ');
                } elseif (preg_match('/^"([^"]+)"$/', $sgRaw, $mQ) === 1) {
                    $sgId = '_sg_' . ($sgAutoCounter++);
                    $sgTitle = $mQ[1];
                } else {
                    $sgId = '_sg_' . ($sgAutoCounter++);
                    $sgTitle = trim($sgRaw, '"\' ');
                }

                $sgTitle = self::cleanMermaidText($sgTitle);
                if (!isset($subgraphs[$sgId])) {
                    $subgraphs[$sgId] = [
                        'id'    => $sgId,
                        'title' => $sgTitle,
                        'nodes' => [],
                        'order' => count($subgraphs),
                    ];
                }
                $sgStack[] = $sgId;
                continue;
            }

            if (preg_match('/^end\s*;?$/i', $line) === 1) {
                if (!empty($sgStack)) {
                    array_pop($sgStack);
                }
                continue;
            }

            $currentSg = !empty($sgStack) ? $sgStack[count($sgStack) - 1] : null;
            $tokens = self::tokenizeFlowchartLine($line);
            if ($tokens === []) {
                continue;
            }

            $registerNode = static function (array $tok) use (&$nodes, &$subgraphs, $currentSg, &$nodeOrder): string {
                $id = $tok['id'];
                // Wenn die ID bereits als Subgraph bekannt ist und keine eigene Knoten-Definition vorliegt,
                // wird die Kante direkt auf den Subgraph-Container verankert (kein Geisterknoten).
                if (isset($subgraphs[$id]) && !$tok['explicit']) {
                    return $id;
                }

                if (!isset($nodes[$id])) {
                    if (count($nodes) >= self::MAX_NODES) {
                        return $id;
                    }
                    $nodes[$id] = [
                        'id'       => $id,
                        'label'    => $tok['explicit'] ? $tok['label'] : $id,
                        'shape'    => $tok['explicit'] ? $tok['shape'] : 'rect',
                        'subgraph' => $currentSg,
                        'order'    => $nodeOrder++,
                    ];
                    if ($currentSg !== null) {
                        $subgraphs[$currentSg]['nodes'][] = $id;
                    }
                } elseif ($tok['explicit']) {
                    // Explizites Label/Form nachpflegen, aber ursprüngliche Subgraph-Zugehörigkeit beibehalten
                    $nodes[$id]['label'] = $tok['label'];
                    $nodes[$id]['shape'] = $tok['shape'];
                    if ($nodes[$id]['subgraph'] === null && $currentSg !== null) {
                        $nodes[$id]['subgraph'] = $currentSg;
                        $subgraphs[$currentSg]['nodes'][] = $id;
                    }
                }

                return $id;
            };

            $prevId = null;
            $pendingEdge = null;
            foreach ($tokens as $tok) {
                if ($tok['type'] === 'node') {
                    $curId = $registerNode($tok);
                    if ($prevId !== null && $pendingEdge !== null && count($edges) < self::MAX_EDGES) {
                        $edges[] = [
                            'from'          => $prevId,
                            'to'            => $curId,
                            'label'         => $pendingEdge['label'],
                            'style'         => $pendingEdge['style'],
                            'bidirectional' => $pendingEdge['bidirectional'],
                            'undirected'    => $pendingEdge['undirected'],
                        ];
                    }
                    $prevId = $curId;
                    $pendingEdge = null;
                } elseif ($tok['type'] === 'edge') {
                    $pendingEdge = $tok;
                }
            }
        }

        // Kanten mit unregistrierten Endpunkten verwerfen (z. B. nach MAX_NODES-Grenze)
        $validEdges = [];
        foreach ($edges as $e) {
            $fromValid = isset($nodes[$e['from']]) || (isset($subgraphs[$e['from']]) && !empty($subgraphs[$e['from']]['nodes']));
            $toValid = isset($nodes[$e['to']]) || (isset($subgraphs[$e['to']]) && !empty($subgraphs[$e['to']]['nodes']));
            if ($fromValid && $toValid && $e['from'] !== $e['to']) {
                $validEdges[] = $e;
            }
        }

        return [
            'direction' => $direction,
            'nodes'     => $nodes,
            'subgraphs' => $subgraphs,
            'edges'     => $validEdges,
        ];
    }

    /**
     * Zeichenbasierter Tokenizer für eine Flowchart-Zeile (respektiert Anführungszeichen und Klammern in Labels).
     *
     * @return list<array<string, mixed>>
     */
    private static function tokenizeFlowchartLine(string $line): array
    {
        $line = rtrim($line, "; \t");
        $len = strlen($line);
        $pos = 0;
        $tokens = [];

        while ($pos < $len) {
            while ($pos < $len && ctype_space($line[$pos])) {
                $pos++;
            }
            if ($pos >= $len) {
                break;
            }

            // Prüfe zuerst auf Kantenoperator (sobald bereits ein Knoten erkannt wurde)
            if (!empty($tokens) && $tokens[count($tokens) - 1]['type'] === 'node') {
                $edgeTok = self::consumeFlowchartEdge($line, $pos, $len);
                if ($edgeTok !== null) {
                    $tokens[] = $edgeTok['token'];
                    $pos = $edgeTok['nextPos'];
                    continue;
                }
            }

            // Knoten-Bezeichner lesen (Bindestriche nur innerhalb des Namens, nie als Pfeil-Präfix)
            if (preg_match('/\G([a-zA-Z0-9_]+(?:-(?![->.\s])[a-zA-Z0-9_]+)*)/', $line, $idMatch, 0, $pos) !== 1) {
                break;
            }
            $id = $idMatch[1];
            $pos += strlen($id);

            $explicit = false;
            $shape = 'rect';
            $label = $id;

            // Optionale Knotenform direkt nach ID (ohne führenden Whitespace)
            if ($pos < $len) {
                $two = substr($line, $pos, 2);
                $one = $line[$pos];

                $delimSpec = null;
                if ($two === '[(') {
                    $delimSpec = ['open' => '[(', 'close' => ')]', 'shape' => 'cylinder'];
                } elseif ($two === '([') {
                    $delimSpec = ['open' => '([', 'close' => '])', 'shape' => 'stadium'];
                } elseif ($two === '((') {
                    $delimSpec = ['open' => '((', 'close' => '))', 'shape' => 'circle'];
                } elseif ($two === '[[') {
                    $delimSpec = ['open' => '[[', 'close' => ']]', 'shape' => 'rect'];
                } elseif ($one === '[') {
                    $delimSpec = ['open' => '[', 'close' => ']', 'shape' => 'rect'];
                } elseif ($one === '(') {
                    $delimSpec = ['open' => '(', 'close' => ')', 'shape' => 'rounded'];
                } elseif ($one === '{') {
                    $delimSpec = ['open' => '{', 'close' => '}', 'shape' => 'diamond'];
                }

                if ($delimSpec !== null) {
                    $consumed = self::consumeBalancedDelimiter($line, $pos, $delimSpec['open'], $delimSpec['close']);
                    if ($consumed !== null) {
                        $explicit = true;
                        $shape = $delimSpec['shape'];
                        $label = self::cleanMermaidText($consumed['content']);
                        $pos = $consumed['nextPos'];
                    }
                }
            }

            // Optionales :::className überspringen
            if ($pos < $len && substr($line, $pos, 3) === ':::') {
                $pos += 3;
                while ($pos < $len && (ctype_alnum($line[$pos]) || $line[$pos] === '_' || $line[$pos] === '-')) {
                    $pos++;
                }
            }

            $tokens[] = [
                'type'     => 'node',
                'id'       => $id,
                'explicit' => $explicit,
                'shape'    => $shape,
                'label'    => $label,
            ];
        }

        return $tokens;
    }

    /**
     * Liest einen balancierten Knoten-Begrenzer (`[...]`, `[(...)]`, `{...}`, `(...)`) unter Schutz von `"..."`.
     *
     * @return array{content: string, nextPos: int}|null
     */
    private static function consumeBalancedDelimiter(string $line, int $startPos, string $open, string $close): ?array
    {
        $len = strlen($line);
        $openLen = strlen($open);
        $closeLen = strlen($close);
        $p = $startPos + $openLen;
        $inQuote = false;
        $depth = 1;

        while ($p < $len) {
            $ch = $line[$p];
            if ($ch === '"' && ($p === 0 || $line[$p - 1] !== '\\')) {
                $inQuote = !$inQuote;
                $p++;
                continue;
            }
            if (!$inQuote) {
                if (substr($line, $p, $closeLen) === $close) {
                    $depth--;
                    if ($depth === 0) {
                        $raw = substr($line, $startPos + $openLen, $p - ($startPos + $openLen));
                        return ['content' => $raw, 'nextPos' => $p + $closeLen];
                    }
                    $p += $closeLen;
                    continue;
                }
                if ($openLen === 1 && $ch === $open) {
                    $depth++;
                }
            }
            $p++;
        }

        return null;
    }

    /**
     * Liest einen Mermaid-Kantenoperator inkl. optionalem Inline-Label (`-- Text -->` oder `-->|Text|`).
     *
     * @return array{token: array<string, mixed>, nextPos: int}|null
     */
    private static function consumeFlowchartEdge(string $line, int $pos, int $len): ?array
    {
        $rest = substr($line, $pos);
        $label = '';
        $style = 'solid';
        $bidirectional = false;
        $undirected = false;
        $matchedLen = 0;

        // Form 1: Inline-Text-Syntax (-- Label -->, -. Label .->, == Label ==>)
        if (preg_match('/^--\s+(.+?)\s+(-->|---)/', $rest, $mInline) === 1) {
            $label = self::cleanMermaidText($mInline[1]);
            $undirected = $mInline[2] === '---';
            $matchedLen = strlen($mInline[0]);
        } elseif (preg_match('/^-\.\s+(.+?)\s+\.->/', $rest, $mDashInline) === 1) {
            $label = self::cleanMermaidText($mDashInline[1]);
            $style = 'dashed';
            $matchedLen = strlen($mDashInline[0]);
        } elseif (preg_match('/^==\s+(.+?)\s+==>/', $rest, $mBoldInline) === 1) {
            $label = self::cleanMermaidText($mBoldInline[1]);
            $style = 'bold';
            $matchedLen = strlen($mBoldInline[0]);
        } elseif (preg_match('/^(<-->|<==>|-\.->|-\.-|===>|==>|===|--->|-->|---|->)/', $rest, $mOp) === 1) {
            $op = $mOp[1];
            $matchedLen = strlen($op);
            if ($op === '<-->' || $op === '<==>') {
                $bidirectional = true;
                $style = $op === '<==>' ? 'bold' : 'solid';
            } elseif (str_contains($op, '.')) {
                $style = 'dashed';
                $undirected = $op === '-.-';
            } elseif (str_starts_with($op, '==')) {
                $style = 'bold';
                $undirected = $op === '===';
            } elseif ($op === '---') {
                $undirected = true;
            }
        } else {
            return null;
        }

        $nextPos = $pos + $matchedLen;

        // Form 2: Optionales Pipe-Label direkt nach dem Operator (|Label| oder |"Label"|)
        while ($nextPos < $len && ctype_space($line[$nextPos])) {
            $nextPos++;
        }
        if ($nextPos < $len && $line[$nextPos] === '|') {
            $p = $nextPos + 1;
            $inQuote = false;
            while ($p < $len) {
                $ch = $line[$p];
                if ($ch === '"' && $line[$p - 1] !== '\\') {
                    $inQuote = !$inQuote;
                } elseif (!$inQuote && $ch === '|') {
                    $label = self::cleanMermaidText(substr($line, $nextPos + 1, $p - ($nextPos + 1)));
                    $nextPos = $p + 1;
                    break;
                }
                $p++;
            }
        }

        return [
            'token' => [
                'type'          => 'edge',
                'label'         => $label,
                'style'         => $style,
                'bidirectional' => $bidirectional,
                'undirected'    => $undirected,
            ],
            'nextPos' => $nextPos,
        ];
    }

    /**
     * Subgraph-Band-Layout: Jeder Subgraph bildet ein konsistentes horizontales Architektur-Band;
     * Kreuzkanten nach unten/oben werden kollisionsfrei über Außenkanäle geführt.
     *
     * @param array<string, mixed> $parsed
     * @return array{width: int, height: int, subgraphBoxes: list<array<string, mixed>>, nodeBoxes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    private static function layoutFlowchartWithSubgraphs(array $parsed): array
    {
        $nodes = $parsed['nodes'];
        $subgraphs = $parsed['subgraphs'];
        $edges = $parsed['edges'];

        // 1. Knotenmaße berechnen
        $metrics = [];
        foreach ($nodes as $id => $n) {
            $metrics[$id] = self::measureFlowchartNode($n['label'], $n['shape'], 240);
        }

        // 2. Bänder bilden (jeder nicht-leere Subgraph + zusammenhängende ungruppierte Komponenten)
        $bands = [];
        $nodeToBand = [];
        $subgraphToBand = [];

        foreach ($subgraphs as $sgId => $sg) {
            if (empty($sg['nodes'])) {
                continue;
            }
            $bandKey = 'sg:' . $sgId;
            $minOrder = PHP_INT_MAX;
            foreach ($sg['nodes'] as $nid) {
                $minOrder = min($minOrder, (int) $nodes[$nid]['order']);
                $nodeToBand[$nid] = $bandKey;
            }
            $subgraphToBand[$sgId] = $bandKey;
            $bands[$bandKey] = [
                'key'        => $bandKey,
                'isSubgraph' => true,
                'sgId'       => $sgId,
                'title'      => $sg['title'],
                'nodes'      => $sg['nodes'],
                'minOrder'   => $minOrder,
            ];
        }

        // Ungruppierte Knoten in Zusammenhangskomponenten zerlegen
        $ungroupedIds = [];
        foreach ($nodes as $id => $n) {
            if ($n['subgraph'] === null) {
                $ungroupedIds[$id] = true;
            }
        }
        $visitedUngrouped = [];
        $ugCompIdx = 0;
        foreach (array_keys($ungroupedIds) as $seedId) {
            if (isset($visitedUngrouped[$seedId])) {
                continue;
            }
            $comp = [];
            $queue = [$seedId];
            $visitedUngrouped[$seedId] = true;
            while (!empty($queue)) {
                $cur = array_shift($queue);
                $comp[] = $cur;
                foreach ($edges as $e) {
                    if ($e['from'] === $cur && isset($ungroupedIds[$e['to']]) && !isset($visitedUngrouped[$e['to']])) {
                        $visitedUngrouped[$e['to']] = true;
                        $queue[] = $e['to'];
                    } elseif ($e['to'] === $cur && isset($ungroupedIds[$e['from']]) && !isset($visitedUngrouped[$e['from']])) {
                        $visitedUngrouped[$e['from']] = true;
                        $queue[] = $e['from'];
                    }
                }
            }
            usort($comp, static fn (string $a, string $b): int => $nodes[$a]['order'] <=> $nodes[$b]['order']);
            $bandKey = 'ug:' . ($ugCompIdx++);
            $minOrder = (int) $nodes[$comp[0]]['order'];
            foreach ($comp as $nid) {
                $nodeToBand[$nid] = $bandKey;
            }
            $bands[$bandKey] = [
                'key'        => $bandKey,
                'isSubgraph' => false,
                'sgId'       => null,
                'title'      => '',
                'nodes'      => $comp,
                'minOrder'   => $minOrder,
            ];
        }

        // Bänder nach ursprünglicher Deklarationsreihenfolge sortieren (stabil & vorhersehbar für Architekturschichten)
        uasort($bands, static fn (array $a, array $b): int => $a['minOrder'] <=> $b['minOrder']);
        $bandKeys = array_keys($bands);
        $bandIndexMap = array_flip($bandKeys);

        // 3. Internes horizontales Layout je Band berechnen
        $bandLayouts = [];
        $maxInnerWidth = 860.0;

        foreach ($bandKeys as $bKey) {
            $band = $bands[$bKey];
            $bNodes = $band['nodes'];
            $bNodeSet = array_flip($bNodes);

            // Interne Kanten innerhalb dieses Bandes sammeln
            $intraEdges = [];
            foreach ($edges as $e) {
                if (isset($bNodeSet[$e['from']], $bNodeSet[$e['to']])) {
                    $intraEdges[] = $e;
                }
            }

            // Interne Zusammenhangskomponenten ermitteln und horizontal anordnen
            $subComps = self::findConnectedComponents($bNodes, $intraEdges);
            $localPositions = [];
            $cursorX = 0.0;
            $rowY = 0.0;
            $rowMaxH = 0.0;
            $bandMaxW = 0.0;
            $bandMaxH = 0.0;
            $maxRowWidth = 960.0;
            $compGapX = 30.0;
            $rowGapY = 26.0;

            foreach ($subComps as $compIds) {
                $compBox = self::layoutIntraBandComponent($compIds, $intraEdges, $metrics, $nodes);
                if ($cursorX > 0.0 && ($cursorX + $compGapX + $compBox['width']) > $maxRowWidth) {
                    $rowY += $rowMaxH + $rowGapY;
                    $cursorX = 0.0;
                    $rowMaxH = 0.0;
                }
                $offsetX = $cursorX > 0.0 ? ($cursorX + $compGapX) : 0.0;
                foreach ($compBox['positions'] as $nid => $pos) {
                    $localPositions[$nid] = [
                        'x' => $offsetX + $pos['x'],
                        'y' => $rowY + $pos['y'],
                        'w' => $pos['w'],
                        'h' => $pos['h'],
                    ];
                }
                $cursorX = $offsetX + $compBox['width'];
                $rowMaxH = max($rowMaxH, $compBox['height']);
                $bandMaxW = max($bandMaxW, $cursorX);
                $bandMaxH = max($bandMaxH, $rowY + $rowMaxH);
            }

            // Kompakte vertikale Zentrierung innerhalb einer einreihigen Komponente
            $padX = $band['isSubgraph'] ? 22.0 : 8.0;
            $padTop = $band['isSubgraph'] ? 38.0 : 6.0;
            $padBottom = $band['isSubgraph'] ? 18.0 : 6.0;
            $totalW = $bandMaxW + ($padX * 2);
            $totalH = $bandMaxH + $padTop + $padBottom;
            $maxInnerWidth = max($maxInnerWidth, $totalW);

            $bandLayouts[$bKey] = [
                'localPositions' => $localPositions,
                'contentW'       => $bandMaxW,
                'contentH'       => $bandMaxH,
                'padX'           => $padX,
                'padTop'         => $padTop,
                'padBottom'      => $padBottom,
                'height'         => $totalH,
            ];
        }

        // 4. Prüfen, ob Außenkanäle links/rechts für Rück- und Sprungkanten benötigt werden
        $hasLeftChannel = false;
        $hasRightChannel = false;
        foreach ($edges as $e) {
            $fb = $nodeToBand[$e['from']] ?? $subgraphToBand[$e['from']] ?? null;
            $tb = $nodeToBand[$e['to']] ?? $subgraphToBand[$e['to']] ?? null;
            if ($fb === null || $tb === null || $fb === $tb) {
                continue;
            }
            $fi = (int) $bandIndexMap[$fb];
            $ti = (int) $bandIndexMap[$tb];
            if ($ti < $fi) {
                $hasLeftChannel = true;
            } elseif ($ti > $fi + 1) {
                $hasRightChannel = true;
            }
        }

        $leftMargin = $hasLeftChannel ? 58.0 : 24.0;
        $rightMargin = $hasRightChannel ? 58.0 : 24.0;
        $topMargin = 20.0;
        $bandGapY = 42.0;

        // 5. Globale Koordinaten aller Bänder & Knoten vergeben
        $subgraphBoxes = [];
        $nodeBoxes = [];
        $sgRectById = [];
        $currentY = $topMargin;
        $sgVisualIdx = 0;

        // Ein- und Ausgangsgrade für semantische Knoten-Akzentuierung berechnen
        [$inDeg, $outDeg] = self::computeNodeDegrees($nodes, $edges);

        foreach ($bandKeys as $bKey) {
            $band = $bands[$bKey];
            $bl = $bandLayouts[$bKey];
            $bandX = $leftMargin;
            $bandW = $maxInnerWidth;
            $bandH = $bl['height'];

            if ($band['isSubgraph']) {
                $sgBox = [
                    'id'    => $band['sgId'],
                    'title' => $band['title'],
                    'x'     => $bandX,
                    'y'     => $currentY,
                    'w'     => $bandW,
                    'h'     => $bandH,
                    'index' => $sgVisualIdx++,
                ];
                $subgraphBoxes[] = $sgBox;
                $sgRectById[(string) $band['sgId']] = $sgBox;
            }

            // Inhalt im Band horizontal zentrieren
            $centerOffsetX = $bandX + (($bandW - $bl['contentW']) / 2);
            foreach ($bl['localPositions'] as $nid => $lp) {
                $n = $nodes[$nid];
                $m = $metrics[$nid];
                $nodeBoxes[$nid] = [
                    'id'    => $nid,
                    'x'     => $centerOffsetX + $lp['x'],
                    'y'     => $currentY + $bl['padTop'] + $lp['y'],
                    'w'     => $lp['w'],
                    'h'     => $lp['h'],
                    'lines' => $m['lines'],
                    'shape' => $n['shape'],
                    'role'  => self::classifyFlowchartNodeRole($n['shape'], $inDeg[$nid] ?? 0, $outDeg[$nid] ?? 0),
                ];
            }

            $currentY += $bandH + $bandGapY;
        }

        $totalWidth = (int) ceil($leftMargin + $maxInnerWidth + $rightMargin);
        $totalHeight = (int) ceil($currentY - $bandGapY + 24.0);

        // 6. Alle Kanten routen
        $renderedEdges = [];
        $leftChannelIdx = 0;
        $rightChannelIdx = 0;

        foreach ($edges as $e) {
            $fromBox = $nodeBoxes[$e['from']] ?? $sgRectById[$e['from']] ?? null;
            $toBox = $nodeBoxes[$e['to']] ?? $sgRectById[$e['to']] ?? null;
            if ($fromBox === null || $toBox === null) {
                continue;
            }

            $fb = $nodeToBand[$e['from']] ?? $subgraphToBand[$e['from']] ?? '';
            $tb = $nodeToBand[$e['to']] ?? $subgraphToBand[$e['to']] ?? '';
            $fi = (int) ($bandIndexMap[$fb] ?? 0);
            $ti = (int) ($bandIndexMap[$tb] ?? 0);

            $isBack = ($ti < $fi);
            $isSkip = ($ti > $fi + 1);
            $isSameBand = ($fi === $ti);

            $fromCx = $fromBox['x'] + $fromBox['w'] / 2;
            $fromCy = $fromBox['y'] + $fromBox['h'] / 2;
            $toCx = $toBox['x'] + $toBox['w'] / 2;
            $toCy = $toBox['y'] + $toBox['h'] / 2;

            if ($isSameBand) {
                if (abs($fromCy - $toCy) <= max($fromBox['h'], $toBox['h']) * 0.6) {
                    // Horizontale Verbindung im selben Band
                    if ($toCx >= $fromCx) {
                        $x1 = $fromBox['x'] + $fromBox['w'];
                        $y1 = $fromCy;
                        $x2 = $toBox['x'] - 2;
                        $y2 = $toCy;
                    } else {
                        $x1 = $fromBox['x'];
                        $y1 = $fromCy;
                        $x2 = $toBox['x'] + $toBox['w'] + 2;
                        $y2 = $toCy;
                    }
                    $dx = ($x2 - $x1) * 0.45;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                        . ' C ' . self::fmt($x1 + $dx) . ' ' . self::fmt($y1)
                        . ', ' . self::fmt($x2 - $dx) . ' ' . self::fmt($y2)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $labelX = ($x1 + $x2) / 2;
                    $labelY = ($y1 + $y2) / 2 - 12;
                } else {
                    // Vertikale Verbindung zwischen Unterzeilen desselben Bandes
                    $goDown = $toCy > $fromCy;
                    $x1 = $fromCx;
                    $y1 = $goDown ? ($fromBox['y'] + $fromBox['h']) : $fromBox['y'];
                    $x2 = $toCx;
                    $y2 = $goDown ? ($toBox['y'] - 2) : ($toBox['y'] + $toBox['h'] + 2);
                    $midY = ($y1 + $y2) / 2;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                        . ' C ' . self::fmt($x1) . ' ' . self::fmt($midY)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($midY)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $labelX = ($x1 + $x2) / 2;
                    $labelY = $midY;
                }
            } elseif ($isBack) {
                // Aufwärts-Rückkopplung sauber über linken Außenkanal führen
                $channelX = max(14.0, $leftMargin - 18.0 - (($leftChannelIdx++) * 10.0));
                $x1 = $fromBox['x'];
                $y1 = $fromCy;
                $x2 = $toBox['x'] - 2;
                $y2 = $toCy;
                $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                    . ' L ' . self::fmt($channelX + 8) . ' ' . self::fmt($y1)
                    . ' Q ' . self::fmt($channelX) . ' ' . self::fmt($y1) . ', ' . self::fmt($channelX) . ' ' . self::fmt($y1 - 8)
                    . ' L ' . self::fmt($channelX) . ' ' . self::fmt($y2 + 8)
                    . ' Q ' . self::fmt($channelX) . ' ' . self::fmt($y2) . ', ' . self::fmt($channelX + 8) . ' ' . self::fmt($y2)
                    . ' L ' . self::fmt($x2) . ' ' . self::fmt($y2);
                $labelX = $channelX + 54;
                $labelY = ($y1 + $y2) / 2;
            } elseif ($isSkip) {
                // Abwärts-Sprungkante über rechten Außenkanal führen (schneidet keine Zwischenbänder)
                $channelX = min($totalWidth - 14.0, $leftMargin + $maxInnerWidth + 18.0 + (($rightChannelIdx++) * 10.0));
                $x1 = $fromBox['x'] + $fromBox['w'];
                $y1 = $fromCy;
                $x2 = $toBox['x'] + $toBox['w'] + 2;
                $y2 = $toCy;
                $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                    . ' L ' . self::fmt($channelX - 8) . ' ' . self::fmt($y1)
                    . ' Q ' . self::fmt($channelX) . ' ' . self::fmt($y1) . ', ' . self::fmt($channelX) . ' ' . self::fmt($y1 + 8)
                    . ' L ' . self::fmt($channelX) . ' ' . self::fmt($y2 - 8)
                    . ' Q ' . self::fmt($channelX) . ' ' . self::fmt($y2) . ', ' . self::fmt($channelX - 8) . ' ' . self::fmt($y2)
                    . ' L ' . self::fmt($x2) . ' ' . self::fmt($y2);
                $labelX = $channelX - 54;
                $labelY = ($y1 + $y2) / 2;
            } else {
                // Reguläre Abwärtskante zum unmittelbar nächsten Band
                $x1 = $fromCx;
                $y1 = $fromBox['y'] + $fromBox['h'];
                $x2 = $toCx;
                $y2 = $toBox['y'] - 2;
                $midY = ($y1 + $y2) / 2;
                $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                    . ' C ' . self::fmt($x1) . ' ' . self::fmt($midY)
                    . ', ' . self::fmt($x2) . ' ' . self::fmt($midY)
                    . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                $labelX = ($x1 + $x2) / 2;
                $labelY = $midY;
            }

            $lblMeasure = self::measureEdgeLabel($e['label'], 26);
            $renderedEdges[] = [
                'path'          => $path,
                'style'         => $e['style'],
                'isBack'        => $isBack,
                'isAccent'      => $e['label'] !== '' && !$isBack,
                'hasStartArrow' => $e['bidirectional'],
                'hasEndArrow'   => !$e['undirected'],
                'labelLines'    => $lblMeasure['lines'],
                'labelW'        => $lblMeasure['w'],
                'labelH'        => $lblMeasure['h'],
                'labelX'        => $labelX,
                'labelY'        => $labelY,
            ];
        }

        return [
            'width'         => $totalWidth,
            'height'        => $totalHeight,
            'subgraphBoxes' => $subgraphBoxes,
            'nodeBoxes'     => array_values($nodeBoxes),
            'edges'         => $renderedEdges,
        ];
    }

    /**
     * Ordnet eine zusammenhängende Komponente innerhalb eines Architektur-Bandes horizontal nach Rängen an.
     *
     * @param list<string> $compIds
     * @param list<array<string, mixed>> $intraEdges
     * @param array<string, array{w: float, h: float, lines: list<string>}> $metrics
     * @param array<string, array<string, mixed>> $nodes
     * @return array{width: float, height: float, positions: array<string, array{x: float, y: float, w: float, h: float}>}
     */
    private static function layoutIntraBandComponent(array $compIds, array $intraEdges, array $metrics, array $nodes): array
    {
        $compSet = array_flip($compIds);
        $localEdges = array_values(array_filter(
            $intraEdges,
            static fn (array $e): bool => isset($compSet[$e['from']], $compSet[$e['to']])
        ));

        [$ranks] = self::assignTopologicalRanks($compIds, $localEdges, $nodes);
        $byRank = [];
        foreach ($compIds as $id) {
            $byRank[$ranks[$id]][] = $id;
        }
        ksort($byRank);

        // Prüfe, ob eine Kante zwischen Spalten ein Label trägt -> etwas größerer Spaltenabstand
        $colHasLabel = [];
        foreach ($localEdges as $e) {
            if ($e['label'] !== '') {
                $rFrom = $ranks[$e['from']];
                $rTo = $ranks[$e['to']];
                $colHasLabel[min($rFrom, $rTo)] = true;
            }
        }

        $colWidths = [];
        $colHeights = [];
        $rowGap = 16.0;
        $maxColH = 0.0;

        foreach ($byRank as $r => $ids) {
            usort($ids, static fn (string $a, string $b): int => $nodes[$a]['order'] <=> $nodes[$b]['order']);
            $byRank[$r] = $ids;
            $cw = 0.0;
            $ch = 0.0;
            foreach ($ids as $idx => $nid) {
                $cw = max($cw, $metrics[$nid]['w']);
                $ch += $metrics[$nid]['h'] + ($idx > 0 ? $rowGap : 0.0);
            }
            $colWidths[$r] = $cw;
            $colHeights[$r] = $ch;
            $maxColH = max($maxColH, $ch);
        }

        $positions = [];
        $cursorX = 0.0;
        $rankKeys = array_keys($byRank);
        foreach ($rankKeys as $posIdx => $r) {
            $ids = $byRank[$r];
            $cw = $colWidths[$r];
            $ch = $colHeights[$r];
            $y = ($maxColH - $ch) / 2;

            foreach ($ids as $nid) {
                $nw = $metrics[$nid]['w'];
                $nh = $metrics[$nid]['h'];
                $positions[$nid] = [
                    'x' => $cursorX + (($cw - $nw) / 2),
                    'y' => $y,
                    'w' => $nw,
                    'h' => $nh,
                ];
                $y += $nh + $rowGap;
            }

            $cursorX += $cw;
            if ($posIdx < count($rankKeys) - 1) {
                $cursorX += isset($colHasLabel[$r]) ? 92.0 : 32.0;
            }
        }

        return [
            'width'     => $cursorX,
            'height'    => $maxColH,
            'positions' => $positions,
        ];
    }

    /**
     * Standard-Layered-Layout für Flowcharts ohne Subgraphs (`flowchart LR`, `RL`, `TD`, `BT`).
     *
     * @param array<string, mixed> $parsed
     * @return array{width: int, height: int, subgraphBoxes: list<array<string, mixed>>, nodeBoxes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    private static function layoutFlowchartLayered(array $parsed): array
    {
        $nodes = $parsed['nodes'];
        $edges = $parsed['edges'];
        $direction = (string) $parsed['direction'];
        $isHorizontal = ($direction === 'LR' || $direction === 'RL');
        $isReversed = ($direction === 'RL' || $direction === 'BT');

        $nodeIds = array_keys($nodes);
        [$ranks, $backEdgeSet] = self::assignTopologicalRanks($nodeIds, $edges, $nodes);

        $byRank = [];
        foreach ($nodeIds as $id) {
            $byRank[$ranks[$id]][] = $id;
        }
        ksort($byRank);

        // Barycenter-Sortierung in zwei Durchläufen zur Minimierung von Kantenkreuzungen
        $rankKeys = array_keys($byRank);
        foreach ($rankKeys as $r) {
            usort($byRank[$r], static fn (string $a, string $b): int => $nodes[$a]['order'] <=> $nodes[$b]['order']);
        }
        $posInRank = [];
        $rebuildPos = static function () use (&$byRank, &$posInRank): void {
            $posInRank = [];
            foreach ($byRank as $ids) {
                foreach ($ids as $idx => $nid) {
                    $posInRank[$nid] = $idx;
                }
            }
        };
        $rebuildPos();
        for ($pass = 0; $pass < 2; $pass++) {
            for ($ri = 1; $ri < count($rankKeys); $ri++) {
                $r = $rankKeys[$ri];
                $bary = [];
                foreach ($byRank[$r] as $nid) {
                    $sum = 0.0;
                    $cnt = 0;
                    foreach ($edges as $eIdx => $e) {
                        if (isset($backEdgeSet[$eIdx]) || $e['to'] !== $nid) {
                            continue;
                        }
                        if (isset($posInRank[$e['from']])) {
                            $sum += $posInRank[$e['from']];
                            $cnt++;
                        }
                    }
                    $bary[$nid] = $cnt > 0 ? ($sum / $cnt) : (float) $posInRank[$nid];
                }
                usort($byRank[$r], static function (string $a, string $b) use ($bary, $nodes): int {
                    $cmp = $bary[$a] <=> $bary[$b];
                    return $cmp !== 0 ? $cmp : ($nodes[$a]['order'] <=> $nodes[$b]['order']);
                });
                $rebuildPos();
            }
        }

        if ($isReversed) {
            $rankKeys = array_reverse($rankKeys);
        }

        // Knotenmaße bestimmen
        $metrics = [];
        foreach ($nodes as $id => $n) {
            $metrics[$id] = self::measureFlowchartNode($n['label'], $n['shape'], $isHorizontal ? 268 : 275);
        }

        // Abstände zwischen Rängen adaptiv vergrößern, wenn Kanten dazwischen Labels tragen
        $gapBetween = [];
        foreach ($edges as $eIdx => $e) {
            if (isset($backEdgeSet[$eIdx]) || $e['label'] === '') {
                continue;
            }
            $rA = $ranks[$e['from']];
            $rB = $ranks[$e['to']];
            if (abs($rA - $rB) === 1) {
                $key = min($rA, $rB);
                $lblM = self::measureEdgeLabel($e['label'], 24);
                $needed = $isHorizontal ? max(72.0, $lblM['w'] + 28.0) : max(60.0, $lblM['h'] + 34.0);
                $gapBetween[$key] = max($gapBetween[$key] ?? 0.0, $needed);
            }
        }

        $hasBackEdges = !empty($backEdgeSet);
        $padX = $isHorizontal ? 30.0 : ($hasBackEdges ? 64.0 : 30.0);
        $padY = $isHorizontal ? ($hasBackEdges ? 58.0 : 28.0) : 28.0;
        $siblingGap = $isHorizontal ? 24.0 : 28.0;

        // Primär- & Sekundär-Ausdehnungen je Rang berechnen
        $primarySpan = [];
        $crossSpan = [];
        $maxCross = 0.0;

        foreach ($rankKeys as $r) {
            $pSpan = 0.0;
            $cSpan = 0.0;
            foreach ($byRank[$r] as $idx => $nid) {
                $nw = $metrics[$nid]['w'];
                $nh = $metrics[$nid]['h'];
                if ($isHorizontal) {
                    $pSpan = max($pSpan, $nw);
                    $cSpan += $nh + ($idx > 0 ? $siblingGap : 0.0);
                } else {
                    $pSpan = max($pSpan, $nh);
                    $cSpan += $nw + ($idx > 0 ? $siblingGap : 0.0);
                }
            }
            $primarySpan[$r] = $pSpan;
            $crossSpan[$r] = $cSpan;
            $maxCross = max($maxCross, $cSpan);
        }

        [$inDeg, $outDeg] = self::computeNodeDegrees($nodes, $edges);
        $nodeBoxes = [];
        $cursorPrimary = $isHorizontal ? $padX : $padY;

        foreach ($rankKeys as $idx => $r) {
            $ids = $byRank[$r];
            $pSpan = $primarySpan[$r];
            $cSpan = $crossSpan[$r];
            $startCross = ($isHorizontal ? $padY : $padX) + (($maxCross - $cSpan) / 2);

            // Einzelner Knoten mit eindeutigen Eltern: sanft auf deren Schwerpunkt ausrichten (z. B. RP -> P in PERMISSIONS.md)
            if (count($ids) === 1 && $idx > 0) {
                $onlyId = $ids[0];
                $parentCenters = [];
                foreach ($edges as $eIdx => $e) {
                    if (isset($backEdgeSet[$eIdx]) || $e['to'] !== $onlyId) {
                        continue;
                    }
                    if (isset($nodeBoxes[$e['from']])) {
                        $pb = $nodeBoxes[$e['from']];
                        $parentCenters[] = $isHorizontal ? ($pb['y'] + $pb['h'] / 2) : ($pb['x'] + $pb['w'] / 2);
                    }
                }
                if ($parentCenters !== []) {
                    $avgParent = array_sum($parentCenters) / count($parentCenters);
                    $nodeCrossSize = $isHorizontal ? $metrics[$onlyId]['h'] : $metrics[$onlyId]['w'];
                    $minCross = $isHorizontal ? $padY : $padX;
                    $maxCrossPos = $minCross + $maxCross - $nodeCrossSize;
                    $startCross = max($minCross, min($maxCrossPos, $avgParent - ($nodeCrossSize / 2)));
                }
            }

            $cursorCross = $startCross;
            foreach ($ids as $nid) {
                $nw = $metrics[$nid]['w'];
                $nh = $metrics[$nid]['h'];
                if ($isHorizontal) {
                    $x = $cursorPrimary + (($pSpan - $nw) / 2);
                    $y = $cursorCross;
                    $cursorCross += $nh + $siblingGap;
                } else {
                    $x = $cursorCross;
                    $y = $cursorPrimary + (($pSpan - $nh) / 2);
                    $cursorCross += $nw + $siblingGap;
                }

                $nodeBoxes[$nid] = [
                    'id'    => $nid,
                    'x'     => $x,
                    'y'     => $y,
                    'w'     => $nw,
                    'h'     => $nh,
                    'lines' => $metrics[$nid]['lines'],
                    'shape' => $nodes[$nid]['shape'],
                    'role'  => self::classifyFlowchartNodeRole($nodes[$nid]['shape'], $inDeg[$nid] ?? 0, $outDeg[$nid] ?? 0),
                ];
            }

            $cursorPrimary += $pSpan;
            if ($idx < count($rankKeys) - 1) {
                $nextR = $rankKeys[$idx + 1];
                $gapKey = min($r, $nextR);
                $defaultGap = $isHorizontal ? 58.0 : 52.0;
                $cursorPrimary += max($defaultGap, $gapBetween[$gapKey] ?? 0.0);
            }
        }

        $totalWidth = (int) ceil($isHorizontal ? ($cursorPrimary + $padX) : ($maxCross + ($padX * 2)));
        $totalHeight = (int) ceil($isHorizontal ? ($maxCross + ($padY * 2)) : ($cursorPrimary + $padY));

        // Kanten routen
        $renderedEdges = [];
        $backLaneIdx = 0;

        foreach ($edges as $eIdx => $e) {
            if (!isset($nodeBoxes[$e['from']], $nodeBoxes[$e['to']])) {
                continue;
            }
            $fb = $nodeBoxes[$e['from']];
            $tb = $nodeBoxes[$e['to']];
            $isBack = isset($backEdgeSet[$eIdx]);
            $rDiff = abs($ranks[$e['to']] - $ranks[$e['from']]);

            $fCx = $fb['x'] + $fb['w'] / 2;
            $fCy = $fb['y'] + $fb['h'] / 2;
            $tCx = $tb['x'] + $tb['w'] / 2;
            $tCy = $tb['y'] + $tb['h'] / 2;

            if ($isBack) {
                $laneOffset = 18.0 + (($backLaneIdx++) * 14.0);
                if ($isHorizontal) {
                    $archY = max(14.0, $padY - $laneOffset);
                    $x1 = $fCx;
                    $y1 = $fb['y'];
                    $x2 = $tCx;
                    $y2 = $tb['y'] - 2;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                        . ' C ' . self::fmt($x1) . ' ' . self::fmt($archY)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($archY)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $labelX = ($x1 + $x2) / 2;
                    $labelY = $archY + 4;
                } else {
                    $archX = max(16.0, $padX - $laneOffset);
                    $x1 = $fb['x'];
                    $y1 = $fCy;
                    $x2 = $tb['x'] - 2;
                    $y2 = $tCy;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                        . ' C ' . self::fmt($archX) . ' ' . self::fmt($y1)
                        . ', ' . self::fmt($archX) . ' ' . self::fmt($y2)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $labelX = $archX + 36;
                    $labelY = ($y1 + $y2) / 2;
                }
            } elseif ($isHorizontal) {
                $goRight = $tCx >= $fCx;
                $x1 = $goRight ? ($fb['x'] + $fb['w']) : $fb['x'];
                $y1 = $fCy;
                $x2 = $goRight ? ($tb['x'] - 2) : ($tb['x'] + $tb['w'] + 2);
                $y2 = $tCy;

                if ($rDiff === 0) {
                    // Gleiche Spalte: vertikale Verbindung
                    $goDown = $tCy > $fCy;
                    $x1 = $fCx;
                    $y1 = $goDown ? ($fb['y'] + $fb['h']) : $fb['y'];
                    $x2 = $tCx;
                    $y2 = $goDown ? ($tb['y'] - 2) : ($tb['y'] + $tb['h'] + 2);
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1) . ' L ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $labelX = $x1;
                    $labelY = ($y1 + $y2) / 2;
                } else {
                    $dx = ($x2 - $x1) * 0.48;
                    $bow = ($rDiff > 1 && abs($y1 - $y2) < 12) ? -28.0 : 0.0;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                        . ' C ' . self::fmt($x1 + $dx) . ' ' . self::fmt($y1 + $bow)
                        . ', ' . self::fmt($x2 - $dx) . ' ' . self::fmt($y2 + $bow)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $labelX = ($x1 + $x2) / 2;
                    $labelY = ($y1 + $y2) / 2 + ($bow * 0.75);
                }
            } else {
                $goDown = $tCy >= $fCy;
                if ($rDiff === 0) {
                    // Gleiche Zeile: horizontale Verbindung
                    $goRight = $tCx >= $fCx;
                    $x1 = $goRight ? ($fb['x'] + $fb['w']) : $fb['x'];
                    $y1 = $fCy;
                    $x2 = $goRight ? ($tb['x'] - 2) : ($tb['x'] + $tb['w'] + 2);
                    $y2 = $tCy;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1) . ' L ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $labelX = ($x1 + $x2) / 2;
                    $labelY = $y1 - 12;
                } else {
                    $x1 = $fCx;
                    $y1 = $goDown ? ($fb['y'] + $fb['h']) : $fb['y'];
                    $x2 = $tCx;
                    $y2 = $goDown ? ($tb['y'] - 2) : ($tb['y'] + $tb['h'] + 2);
                    $dy = ($y2 - $y1) * 0.48;
                    $bow = ($rDiff > 1 && abs($x1 - $x2) < 16) ? 38.0 : 0.0;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                        . ' C ' . self::fmt($x1 + $bow) . ' ' . self::fmt($y1 + $dy)
                        . ', ' . self::fmt($x2 + $bow) . ' ' . self::fmt($y2 - $dy)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $labelX = ($x1 + $x2) / 2 + ($bow * 0.75);
                    $labelY = ($y1 + $y2) / 2;
                }
            }

            $lblM = self::measureEdgeLabel($e['label'], 24);
            $renderedEdges[] = [
                'path'          => $path,
                'style'         => $e['style'],
                'isBack'        => $isBack,
                'isAccent'      => $e['label'] !== '' && !$isBack,
                'hasStartArrow' => $e['bidirectional'],
                'hasEndArrow'   => !$e['undirected'],
                'labelLines'    => $lblM['lines'],
                'labelW'        => $lblM['w'],
                'labelH'        => $lblM['h'],
                'labelX'        => $labelX,
                'labelY'        => $labelY,
            ];
        }

        return [
            'width'         => $totalWidth,
            'height'        => $totalHeight,
            'subgraphBoxes' => [],
            'nodeBoxes'     => array_values($nodeBoxes),
            'edges'         => $renderedEdges,
        ];
    }

    /**
     * Rendert einen einzelnen Flowchart-Knoten inkl. Form (`rect`, `rounded`, `stadium`, `diamond`, `cylinder`, `circle`).
     *
     * @param array<string, mixed> $box
     */
    private static function renderFlowchartNodeSvg(array $box, string $uid): string
    {
        $x = (float) $box['x'];
        $y = (float) $box['y'];
        $w = (float) $box['w'];
        $h = (float) $box['h'];
        $cx = $x + $w / 2;
        $cy = $y + $h / 2;
        $shape = (string) $box['shape'];
        $tone = self::nodeTone((string) $box['role']);
        $lines = $box['lines'];

        $shapeSvg = '';
        $textOffsetY = 0.0;

        if ($shape === 'diamond') {
            $pts = self::fmt($cx) . ',' . self::fmt($y) . ' '
                . self::fmt($x + $w) . ',' . self::fmt($cy) . ' '
                . self::fmt($cx) . ',' . self::fmt($y + $h) . ' '
                . self::fmt($x) . ',' . self::fmt($cy);
            $shapeSvg = '<polygon points="' . $pts . '" fill="' . $tone['bg'] . '" stroke="' . $tone['border'] . '" stroke-width="1.8"/>';
        } elseif ($shape === 'cylinder') {
            $ry = 7.5;
            $rx = $w / 2;
            $bodyD = 'M ' . self::fmt($x) . ' ' . self::fmt($y + $ry)
                . ' L ' . self::fmt($x) . ' ' . self::fmt($y + $h - $ry)
                . ' A ' . self::fmt($rx) . ' ' . self::fmt($ry) . ' 0 0 0 ' . self::fmt($x + $w) . ' ' . self::fmt($y + $h - $ry)
                . ' L ' . self::fmt($x + $w) . ' ' . self::fmt($y + $ry) . ' Z';
            $shapeSvg = '<path d="' . $bodyD . '" fill="' . $tone['bg'] . '" stroke="' . $tone['border'] . '" stroke-width="1.6"/>'
                . '<ellipse cx="' . self::fmt($cx) . '" cy="' . self::fmt($y + $ry) . '" rx="' . self::fmt($rx) . '" ry="' . self::fmt($ry) . '"'
                . ' fill="' . $tone['bg'] . '" stroke="' . $tone['border'] . '" stroke-width="1.6"/>';
            $textOffsetY = 4.0;
        } elseif ($shape === 'circle') {
            $r = min($w, $h) / 2;
            $shapeSvg = '<circle cx="' . self::fmt($cx) . '" cy="' . self::fmt($cy) . '" r="' . self::fmt($r) . '"'
                . ' fill="' . $tone['bg'] . '" stroke="' . $tone['border'] . '" stroke-width="1.8"/>';
        } else {
            $rx = ($shape === 'stadium' || $shape === 'rounded') ? min(20.0, $h / 2) : 7.0;
            $shapeSvg = '<rect x="' . self::fmt($x) . '" y="' . self::fmt($y) . '" width="' . self::fmt($w) . '" height="' . self::fmt($h) . '" rx="' . self::fmt($rx) . '"'
                . ' fill="' . $tone['bg'] . '" stroke="' . $tone['border'] . '" stroke-width="1.6"/>';
        }

        $lineHeight = 14.5;
        $lineCount = count($lines);
        $firstY = ($cy + $textOffsetY) - (($lineCount - 1) * $lineHeight) / 2 + 3.8;

        $textSvg = '';
        foreach ($lines as $idx => $lineText) {
            $isTitleLine = ($idx === 0 && $lineCount > 1);
            $fontWeight = ($idx === 0) ? '700' : '500';
            $fontSize = ($idx === 0) ? '11.2' : '10';
            $fill = $isTitleLine || $idx === 0 ? $tone['text'] : $tone['subtext'];
            $textSvg .= '<text x="' . self::fmt($cx) . '" y="' . self::fmt($firstY + ($idx * $lineHeight)) . '"'
                . ' text-anchor="middle" font-size="' . $fontSize . '" font-weight="' . $fontWeight . '" fill="' . $fill . '">'
                . self::esc($lineText) . '</text>';
        }

        return '<g class="nd-node" filter="url(#' . $uid . '_shadow)">' . $shapeSvg . $textSvg . '</g>';
    }

    // =========================================================================
    // 2. STATE DIAGRAM (dynamischer Parser, Spine/Branch-Layout & Legende)
    // =========================================================================

    /**
     * Rendert Mermaid `stateDiagram` / `stateDiagram-v2` dynamisch als responsives Vektor-SVG
     * inkl. oberer/unterer Verzweigungen, Abkürzungs-/Rücksprungbögen und strukturierter Übergangslegende.
     */
    public static function renderStateDiagram(string $code, ?string $locale = null): string
    {
        $parsed = self::parseStateDiagram($code);
        if (empty($parsed['states'])) {
            return self::renderGenericDiagram($code, $locale);
        }

        $uid = self::nextSvgId($code, $locale);
        $states = $parsed['states'];
        $transitions = $parsed['transitions'];
        $hasStart = $parsed['hasStart'];
        $hasEnd = $parsed['hasEnd'];
        $entryStates = $parsed['entryStates'];
        $exitStates = $parsed['exitStates'];

        // 1. Adjazenz- und Rückkopplungsanalyse
        $adj = [];
        $revAdj = [];
        foreach (array_keys($states) as $sid) {
            $adj[$sid] = [];
            $revAdj[$sid] = [];
        }
        foreach ($transitions as $t) {
            if ($t['from'] !== '[*]' && $t['to'] !== '[*]' && $t['from'] !== $t['to']) {
                $adj[$t['from']][$t['to']] = true;
                $revAdj[$t['to']][$t['from']] = true;
            }
        }

        // Entdeckungsreihenfolge (BFS ab Einstiegszuständen)
        $bfsDist = [];
        $bfsQueue = $entryStates !== [] ? $entryStates : [array_key_first($states)];
        foreach ($bfsQueue as $eId) {
            $bfsDist[$eId] = 0;
        }
        while (!empty($bfsQueue)) {
            $cur = array_shift($bfsQueue);
            foreach (array_keys($adj[$cur] ?? []) as $nxt) {
                if (!isset($bfsDist[$nxt])) {
                    $bfsDist[$nxt] = $bfsDist[$cur] + 1;
                    $bfsQueue[] = $nxt;
                }
            }
        }

        // Seiten-Zweige erkennen:
        // (a) 2-Zyklen (z. B. InProgress <-> PendingCustomer, in_review <-> clarification_needed),
        //     sofern v keinen weiteren Vorwärtsübergang zu Nicht-Ablehnungszuständen oder [*] besitzt
        //     (verhindert, dass Resolved <-> InProgress den Zielzustand Resolved vom Hauptpfad abzieht)
        // (b) Ablehnungs-/Abbruchzustände (rejected, cancelled, aborted, failed)
        $pauseBranchParent = [];
        $rejectStates = [];
        $exitSet = array_flip($exitStates);
        foreach (array_keys($states) as $sid) {
            if (self::isStateRejectLike($sid)) {
                $rejectStates[$sid] = true;
            }
        }
        foreach (array_keys($states) as $u) {
            foreach (array_keys($adj[$u] ?? []) as $v) {
                if (isset($adj[$v][$u]) && ($bfsDist[$u] ?? 999) < ($bfsDist[$v] ?? 999) && !isset($exitSet[$v])) {
                    $hasForwardNonReject = false;
                    foreach (array_keys($adj[$v] ?? []) as $w) {
                        if ($w !== $u && !isset($rejectStates[$w])) {
                            $hasForwardNonReject = true;
                            break;
                        }
                    }
                    if (!$hasForwardNonReject && !isset($pauseBranchParent[$v])) {
                        $pauseBranchParent[$v] = $u;
                    }
                }
            }
        }

        // Hauptpfad (Spine) als längster azyklischer Pfad durch Nicht-Seiten-Zustände bestimmen
        $excludedFromSpine = $pauseBranchParent + $rejectStates;
        $spine = self::findStateMainSpine(array_keys($states), $adj, $entryStates, $exitStates, $excludedFromSpine);
        if ($spine === []) {
            $spine = array_keys($states);
        }
        $spineIndex = array_flip($spine);

        // Nicht auf dem Spine liegende Zustände in obere/untere Bahnen zuordnen
        $topBranches = [];    // list<array{id: string, anchor: string}>
        $bottomBranches = []; // list<array{id: string, anchor: string}>
        $remaining = [];
        foreach (array_keys($states) as $sid) {
            if (!isset($spineIndex[$sid])) {
                $remaining[] = $sid;
            }
        }

        // Pause-Zweige je Anker-Zustand symmetrisch auf Oben/Unten verteilen (1. oben, 2. unten, 3. oben ...)
        $pauseByAnchor = [];
        foreach ($remaining as $sid) {
            if (isset($pauseBranchParent[$sid]) && isset($spineIndex[$pauseBranchParent[$sid]])) {
                $pauseByAnchor[$pauseBranchParent[$sid]][] = $sid;
            }
        }
        $assigned = [];
        foreach ($pauseByAnchor as $anchor => $branchList) {
            $count = count($branchList);
            foreach ($branchList as $idx => $bid) {
                // Bei 2 Zweigen (PendingCustomer/PendingVendor): 1 oben, 1 unten;
                // bei 3 Zweigen (pending_customer/vendor/approval): 2 oben, 1 unten (approval unten nahe rejected!)
                $goBottom = ($count === 2 && $idx === 1) || ($count >= 3 && $idx === $count - 1);
                if ($goBottom) {
                    $bottomBranches[] = ['id' => $bid, 'anchor' => $anchor];
                } else {
                    $topBranches[] = ['id' => $bid, 'anchor' => $anchor];
                }
                $assigned[$bid] = true;
            }
        }

        // Übrige Zustände (insb. rejected / sonstige Nebenzustände) der unteren Bahn zuordnen
        foreach ($remaining as $sid) {
            if (isset($assigned[$sid])) {
                continue;
            }
            $anchor = $spine[0];
            $parentAnchors = [];
            foreach (array_keys($revAdj[$sid] ?? []) as $p) {
                if (isset($spineIndex[$p])) {
                    $parentAnchors[] = $p;
                } elseif (isset($pauseBranchParent[$p]) && isset($spineIndex[$pauseBranchParent[$p]])) {
                    $parentAnchors[] = $pauseBranchParent[$p];
                }
            }
            if ($parentAnchors !== []) {
                // Bei mehreren Vorgängern (z. B. pending_manager & pending_owner -> rejected) mittleren Anker wählen
                usort($parentAnchors, static fn (string $a, string $b): int => $spineIndex[$a] <=> $spineIndex[$b]);
                $anchor = $parentAnchors[(int) floor((count($parentAnchors) - 1) / 2)];
            }
            $bottomBranches[] = ['id' => $sid, 'anchor' => $anchor, 'parents' => $parentAnchors];
            $assigned[$sid] = true;
        }

        // 2. Boxgrößen aller Zustände berechnen
        $stateMetrics = [];
        foreach ($states as $sid => $st) {
            $stateMetrics[$sid] = self::measureStateNode($st['label'], $st['subtitle']);
        }

        // 3. Horizontale X-Koordinaten auf der Hauptachse (Spine)
        $hasTop = !empty($topBranches);
        $hasBottom = !empty($bottomBranches);

        // Prüfen, ob Vorwärts-Abkürzungen (oben) oder Rücksprung-Schleifen (unten) Platz brauchen
        $hasTopArc = false;
        $hasBottomLoop = false;
        foreach ($transitions as $t) {
            if (isset($spineIndex[$t['from']], $spineIndex[$t['to']])) {
                $diff = $spineIndex[$t['to']] - $spineIndex[$t['from']];
                if ($diff > 1) {
                    $hasTopArc = true;
                } elseif ($diff < 0) {
                    $hasBottomLoop = true;
                }
            } elseif (isset($assigned[$t['from']], $spineIndex[$t['to']])) {
                // z. B. rejected -> draft
                if (!isset($pauseBranchParent[$t['from']]) || $pauseBranchParent[$t['from']] !== $t['to']) {
                    $hasBottomLoop = true;
                }
            }
        }

        $spineGapX = 48.0;
        $cursorX = 32.0;
        $startPos = null;
        if ($hasStart) {
            $startPos = ['cx' => $cursorX + 14.0, 'r' => 13.0];
            $cursorX += 28.0 + 38.0;
        }

        $spineCentersX = [];
        $nodeBoxes = [];
        $spineY = 48.0 + ($hasTop ? 108.0 : 0.0) + ($hasTopArc ? 44.0 : 0.0);

        foreach ($spine as $idx => $sid) {
            $m = $stateMetrics[$sid];
            $x = $cursorX;
            $y = $spineY - ($m['h'] / 2);
            $nodeBoxes[$sid] = [
                'id'       => $sid,
                'x'        => $x,
                'y'        => $y,
                'w'        => $m['w'],
                'h'        => $m['h'],
                'label'    => $states[$sid]['label'],
                'subtitle' => $states[$sid]['subtitle'],
                'role'     => self::classifyStateRole($sid),
                'lane'     => 'spine',
            ];
            $spineCentersX[$sid] = $x + ($m['w'] / 2);
            $cursorX += $m['w'] + ($idx < count($spine) - 1 ? $spineGapX : 0.0);
        }

        $endPos = null;
        if ($hasEnd) {
            $cursorX += 38.0;
            $endPos = ['cx' => $cursorX + 15.0, 'r' => 15.0];
            $cursorX += 30.0;
        }
        $totalWidth = max(620.0, $cursorX + 32.0);

        // 4. Obere & untere Zweig-Zustände kollisionsfrei positionieren
        $placeBranchLane = static function (array $branchItems, float $laneCenterY, string $laneName) use (&$nodeBoxes, $stateMetrics, $states, $spineCentersX, &$totalWidth): void {
            if ($branchItems === []) {
                return;
            }
            // Nach Wunsch-X (Anker-Mitte) sortieren
            $entries = [];
            foreach ($branchItems as $item) {
                $sid = $item['id'];
                $m = $stateMetrics[$sid];
                $desiredCx = $spineCentersX[$item['anchor']] ?? 160.0;
                if (!empty($item['parents']) && count($item['parents']) >= 2) {
                    $xs = array_map(static fn (string $p): float => $spineCentersX[$p] ?? $desiredCx, $item['parents']);
                    $desiredCx = (min($xs) + max($xs)) / 2;
                }
                $entries[] = [
                    'id'        => $sid,
                    'desiredCx' => $desiredCx,
                    'w'         => $m['w'],
                    'h'         => $m['h'],
                ];
            }
            usort($entries, static fn (array $a, array $b): int => $a['desiredCx'] <=> $b['desiredCx']);

            // Bei identischem desiredCx (mehrere Zweige am selben Anker) symmetrisch auffächern
            $branchGap = 24.0;
            $placed = [];
            $i = 0;
            $n = count($entries);
            while ($i < $n) {
                $j = $i;
                while ($j + 1 < $n && abs($entries[$j + 1]['desiredCx'] - $entries[$i]['desiredCx']) < 2.0) {
                    $j++;
                }
                $group = array_slice($entries, $i, $j - $i + 1);
                $groupTotalW = 0.0;
                foreach ($group as $gIdx => $g) {
                    $groupTotalW += $g['w'] + ($gIdx > 0 ? $branchGap : 0.0);
                }
                $gStartX = $group[0]['desiredCx'] - ($groupTotalW / 2);
                foreach ($group as $g) {
                    $placed[] = [
                        'id' => $g['id'],
                        'x'  => $gStartX,
                        'w'  => $g['w'],
                        'h'  => $g['h'],
                    ];
                    $gStartX += $g['w'] + $branchGap;
                }
                $i = $j + 1;
            }

            // Überlappungsfreiheit von links nach rechts erzwingen
            $minLeft = 24.0;
            for ($k = 0; $k < count($placed); $k++) {
                if ($k === 0) {
                    if ($placed[0]['x'] < $minLeft) {
                        $placed[0]['x'] = $minLeft;
                    }
                } else {
                    $prevRight = $placed[$k - 1]['x'] + $placed[$k - 1]['w'] + $branchGap;
                    if ($placed[$k]['x'] < $prevRight) {
                        $placed[$k]['x'] = $prevRight;
                    }
                }
                $totalWidth = max($totalWidth, $placed[$k]['x'] + $placed[$k]['w'] + 32.0);
                $sid = $placed[$k]['id'];
                $nodeBoxes[$sid] = [
                    'id'       => $sid,
                    'x'        => $placed[$k]['x'],
                    'y'        => $laneCenterY - ($placed[$k]['h'] / 2),
                    'w'        => $placed[$k]['w'],
                    'h'        => $placed[$k]['h'],
                    'label'    => $states[$sid]['label'],
                    'subtitle' => $states[$sid]['subtitle'],
                    'role'     => self::classifyStateRole($sid),
                    'lane'     => $laneName,
                ];
            }
        };

        $topLaneY = $spineY - 108.0;
        $bottomLaneY = $spineY + 108.0;
        $placeBranchLane($topBranches, $topLaneY, 'top');
        $placeBranchLane($bottomBranches, $bottomLaneY, 'bottom');

        $lowestBoxBottom = $spineY + 34.0;
        foreach ($nodeBoxes as $nb) {
            $lowestBoxBottom = max($lowestBoxBottom, $nb['y'] + $nb['h']);
        }
        $totalHeight = $lowestBoxBottom + ($hasBottomLoop ? 74.0 : 34.0);

        // 5. Übergänge (Pfeile + Nummerierungs-Badges + Legenden-Daten)
        $edgeSvgParts = [];
        $badgeSvgParts = [];
        $legendItems = [];
        $badgeNo = 0;
        $topArcIdx = 0;
        $bottomLoopIdx = 0;
        $pairSeen = [];

        foreach ($transitions as $t) {
            $fromId = $t['from'];
            $toId = $t['to'];
            $labelText = $t['label'];

            $badgeNum = null;
            if ($labelText !== '') {
                $badgeNo++;
                $badgeNum = $badgeNo;
                $legendItems[] = [
                    'num'   => $badgeNum,
                    'from'  => $fromId === '[*]' ? self::label('diagram_start', $locale) : $states[$fromId]['label'],
                    'to'    => $toId === '[*]' ? self::label('diagram_end', $locale) : $states[$toId]['label'],
                    'label' => $labelText,
                ];
            }

            $stroke = 'var(--nd-edge, #64748b)';
            $marker = 'url(#' . $uid . '_st_arrow)';
            $dashed = false;
            $path = '';
            $bx = 0.0;
            $by = 0.0;

            if ($fromId === '[*]' && $startPos !== null && isset($nodeBoxes[$toId])) {
                $tb = $nodeBoxes[$toId];
                $x1 = $startPos['cx'] + $startPos['r'];
                $y1 = $spineY;
                $x2 = $tb['x'] - 2;
                $y2 = $tb['y'] + $tb['h'] / 2;
                $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1) . ' L ' . self::fmt($x2) . ' ' . self::fmt($y2);
                $bx = ($x1 + $x2) / 2;
                $by = $y1 - 14;
            } elseif ($toId === '[*]' && $endPos !== null && isset($nodeBoxes[$fromId])) {
                $fb = $nodeBoxes[$fromId];
                $x1 = $fb['x'] + $fb['w'];
                $y1 = $fb['y'] + $fb['h'] / 2;
                $x2 = $endPos['cx'] - $endPos['r'] - 2;
                $y2 = $spineY;
                $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1) . ' L ' . self::fmt($x2) . ' ' . self::fmt($y2);
                $bx = ($x1 + $x2) / 2;
                $by = $y1 - 14;
            } elseif (isset($nodeBoxes[$fromId], $nodeBoxes[$toId])) {
                $fb = $nodeBoxes[$fromId];
                $tb = $nodeBoxes[$toId];
                $fCx = $fb['x'] + $fb['w'] / 2;
                $fCy = $fb['y'] + $fb['h'] / 2;
                $tCx = $tb['x'] + $tb['w'] / 2;
                $tCy = $tb['y'] + $tb['h'] / 2;

                $isTwoWay = isset($adj[$fromId][$toId], $adj[$toId][$fromId]);
                $pairKey = $fromId < $toId ? ($fromId . '|' . $toId) : ($toId . '|' . $fromId);
                $pairOrder = $pairSeen[$pairKey] ?? 0;
                $pairSeen[$pairKey] = $pairOrder + 1;

                if ($fb['lane'] === 'spine' && $tb['lane'] === 'spine') {
                    $diff = $spineIndex[$toId] - $spineIndex[$fromId];
                    if ($diff === 1) {
                        // Direkter Hauptpfad-Schritt
                        $x1 = $fb['x'] + $fb['w'];
                        $y1 = $fCy;
                        $x2 = $tb['x'] - 2;
                        $y2 = $tCy;
                        if (self::classifyStateRole($toId) === 'success') {
                            $stroke = 'var(--nd-success-border, #059669)';
                            $marker = 'url(#' . $uid . '_st_arrow_green)';
                        }
                        $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1) . ' L ' . self::fmt($x2) . ' ' . self::fmt($y2);
                        $bx = ($x1 + $x2) / 2;
                        $by = $y1 - 14;
                    } elseif ($diff > 1) {
                        // Vorwärts-Abkürzung als sauberer Bogen oben über die Zwischenknoten
                        $arcLift = ($hasTop ? 156.0 : 54.0) + (($topArcIdx++) * 22.0);
                        $arcY = max(16.0, $spineY - $arcLift);
                        $x1 = $fCx + 10;
                        $y1 = $fb['y'];
                        $x2 = $tCx - 10;
                        $y2 = $tb['y'] - 2;
                        $stroke = 'var(--nd-edge-accent, #2563eb)';
                        $marker = 'url(#' . $uid . '_st_arrow_blue)';
                        $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                            . ' C ' . self::fmt($x1) . ' ' . self::fmt($arcY)
                            . ', ' . self::fmt($x2) . ' ' . self::fmt($arcY)
                            . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                        $bx = ($x1 + $x2) / 2;
                        $by = 0.25 * $y1 + 0.75 * $arcY;
                    } else {
                        // Rücksprung (z. B. Resolved -> InProgress) als rote gestrichelte Schleife unten
                        $loopY = $lowestBoxBottom + 36.0 + (($bottomLoopIdx++) * 22.0);
                        $totalHeight = max($totalHeight, $loopY + 24.0);
                        $x1 = $fCx;
                        $y1 = $fb['y'] + $fb['h'];
                        $x2 = $tCx + 12;
                        $y2 = $tb['y'] + $tb['h'] + 2;
                        $stroke = 'var(--nd-danger-border, #dc2626)';
                        $marker = 'url(#' . $uid . '_st_arrow_red)';
                        $dashed = true;
                        $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                            . ' C ' . self::fmt($x1) . ' ' . self::fmt($loopY)
                            . ', ' . self::fmt($x2) . ' ' . self::fmt($loopY)
                            . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                        $bx = ($x1 + $x2) / 2;
                        $by = 0.25 * $y1 + 0.75 * $loopY;
                    }
                } elseif ($fb['lane'] === 'bottom' && $tb['lane'] === 'spine' && !$isTwoWay) {
                    // z. B. rejected -> draft (Neuantrag) als gestrichelte Rückschleife unten
                    $loopY = $lowestBoxBottom + 34.0 + (($bottomLoopIdx++) * 22.0);
                    $totalHeight = max($totalHeight, $loopY + 24.0);
                    $x1 = $fCx - 12;
                    $y1 = $fb['y'] + $fb['h'];
                    $x2 = $tCx;
                    $y2 = $tb['y'] + $tb['h'] + 2;
                    $stroke = 'var(--nd-edge-accent, #2563eb)';
                    $marker = 'url(#' . $uid . '_st_arrow_blue)';
                    $dashed = true;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                        . ' C ' . self::fmt($x1) . ' ' . self::fmt($loopY)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($loopY)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $bx = ($x1 + $x2) / 2;
                    $by = 0.25 * $y1 + 0.75 * $loopY;
                } elseif ($fb['lane'] === $tb['lane']) {
                    // Horizontale Verbindung in derselben Nebenbahn (z. B. pending_approval -> rejected)
                    $goRight = $tCx >= $fCx;
                    $x1 = $goRight ? ($fb['x'] + $fb['w']) : $fb['x'];
                    $y1 = $fCy;
                    $x2 = $goRight ? ($tb['x'] - 2) : ($tb['x'] + $tb['w'] + 2);
                    $y2 = $tCy;
                    if (self::classifyStateRole($toId) === 'danger') {
                        $stroke = 'var(--nd-danger-border, #dc2626)';
                        $marker = 'url(#' . $uid . '_st_arrow_red)';
                    }
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1) . ' L ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $bx = ($x1 + $x2) / 2;
                    $by = $y1 - 12;
                } else {
                    // Vertikale / diagonale Zweig-Verbindung (Spine <-> Top oder Spine <-> Bottom)
                    $goingUp = $tCy < $fCy;
                    $shift = $isTwoWay ? ($pairOrder === 0 ? -14.0 : 14.0) : 0.0;
                    $x1 = $fCx + $shift;
                    $y1 = $goingUp ? $fb['y'] : ($fb['y'] + $fb['h']);
                    $x2 = $tCx + $shift;
                    $y2 = $goingUp ? ($tb['y'] + $tb['h'] + 2) : ($tb['y'] - 2);

                    if ($fb['lane'] === 'spine' && self::classifyStateRole($toId) === 'danger') {
                        $stroke = 'var(--nd-danger-border, #dc2626)';
                        $marker = 'url(#' . $uid . '_st_arrow_red)';
                    } elseif ($fb['lane'] === 'spine') {
                        $stroke = 'var(--nd-warning-border, #d97706)';
                        $marker = 'url(#' . $uid . '_st_arrow_amber)';
                        $dashed = true;
                    } else {
                        $stroke = 'var(--nd-edge-accent, #2563eb)';
                        $marker = 'url(#' . $uid . '_st_arrow_blue)';
                    }

                    $midY = ($y1 + $y2) / 2;
                    $path = 'M ' . self::fmt($x1) . ' ' . self::fmt($y1)
                        . ' C ' . self::fmt($x1) . ' ' . self::fmt($midY)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($midY)
                        . ', ' . self::fmt($x2) . ' ' . self::fmt($y2);
                    $bx = ($x1 + $x2) / 2 + ($isTwoWay ? ($pairOrder === 0 ? -12.0 : 12.0) : 0.0);
                    $by = $midY;
                }
            }

            if ($path === '') {
                continue;
            }

            $dashAttr = $dashed ? ' stroke-dasharray="5 3"' : '';
            $titleTag = $labelText !== '' ? '<title>' . self::esc($labelText) . '</title>' : '';
            $edgeSvgParts[] = '<path d="' . $path . '" fill="none" stroke="' . $stroke . '"'
                . ' stroke-width="1.85"' . $dashAttr . ' marker-end="' . $marker . '">' . $titleTag . '</path>';

            if ($badgeNum !== null) {
                $bxClamped = max(14.0, min($totalWidth - 14.0, $bx));
                $byClamped = max(14.0, min($totalHeight - 14.0, $by));
                $badgeSvgParts[] = '<g class="nd-step-badge">'
                    . '<title>' . self::esc($labelText) . '</title>'
                    . '<circle cx="' . self::fmt($bxClamped) . '" cy="' . self::fmt($byClamped) . '" r="9.5"'
                    . ' fill="var(--nd-pill-bg, #ffffff)" stroke="' . $stroke . '" stroke-width="1.3"/>'
                    . '<text x="' . self::fmt($bxClamped) . '" y="' . self::fmt($byClamped + 3.4) . '"'
                    . ' text-anchor="middle" font-size="9.5" font-weight="700" fill="var(--nd-text-main, #0f172a)">'
                    . $badgeNum . '</text>'
                    . '</g>';
            }
        }

        // 6. Start-, Zustands- und Endknoten zeichnen
        $nodeSvgParts = [];
        if ($startPos !== null) {
            $nodeSvgParts[] = '<g class="nd-start">'
                . '<circle cx="' . self::fmt($startPos['cx']) . '" cy="' . self::fmt($spineY) . '" r="' . self::fmt($startPos['r']) . '" fill="var(--nd-terminal, #0f172a)"/>'
                . '<text x="' . self::fmt($startPos['cx']) . '" y="' . self::fmt($spineY + 30) . '" text-anchor="middle" font-size="10.5" font-weight="600" fill="var(--nd-text-muted, #64748b)">'
                . self::esc(self::label('diagram_start', $locale)) . '</text>'
                . '</g>';
        }

        foreach ($nodeBoxes as $nb) {
            $tone = self::nodeTone((string) $nb['role']);
            $cx = $nb['x'] + $nb['w'] / 2;
            $cy = $nb['y'] + $nb['h'] / 2;
            $hasSub = $nb['subtitle'] !== '';
            $titleY = $hasSub ? ($cy - 3.0) : ($cy + 4.2);

            $nodeSvg = '<g class="nd-state" filter="url(#' . $uid . '_st_shadow)">'
                . '<rect x="' . self::fmt($nb['x']) . '" y="' . self::fmt($nb['y']) . '" width="' . self::fmt($nb['w']) . '" height="' . self::fmt($nb['h']) . '" rx="9"'
                . ' fill="' . $tone['bg'] . '" stroke="' . $tone['border'] . '" stroke-width="2"/>'
                . '<text x="' . self::fmt($cx) . '" y="' . self::fmt($titleY) . '" text-anchor="middle" font-size="12.5" font-weight="700" fill="' . $tone['text'] . '">'
                . self::esc((string) $nb['label']) . '</text>';
            if ($hasSub) {
                $nodeSvg .= '<text x="' . self::fmt($cx) . '" y="' . self::fmt($cy + 13.5) . '" text-anchor="middle" font-size="9.8" font-weight="500" fill="' . $tone['subtext'] . '">'
                    . self::esc((string) $nb['subtitle']) . '</text>';
            }
            $nodeSvg .= '</g>';
            $nodeSvgParts[] = $nodeSvg;
        }

        if ($endPos !== null) {
            $nodeSvgParts[] = '<g class="nd-end">'
                . '<circle cx="' . self::fmt($endPos['cx']) . '" cy="' . self::fmt($spineY) . '" r="' . self::fmt($endPos['r']) . '" fill="var(--nd-pill-bg, #ffffff)" stroke="var(--nd-terminal, #0f172a)" stroke-width="2"/>'
                . '<circle cx="' . self::fmt($endPos['cx']) . '" cy="' . self::fmt($spineY) . '" r="9" fill="var(--nd-terminal, #0f172a)"/>'
                . '<text x="' . self::fmt($endPos['cx']) . '" y="' . self::fmt($spineY + 32) . '" text-anchor="middle" font-size="10.5" font-weight="600" fill="var(--nd-text-muted, #64748b)">'
                . self::esc(self::label('diagram_end', $locale)) . '</text>'
                . '</g>';
        }

        $svgW = (int) ceil($totalWidth);
        $svgH = (int) ceil($totalHeight);

        $defs = '<defs>'
            . '<marker id="' . $uid . '_st_arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-edge, #64748b)"/></marker>'
            . '<marker id="' . $uid . '_st_arrow_amber" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-warning-border, #d97706)"/></marker>'
            . '<marker id="' . $uid . '_st_arrow_green" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-success-border, #059669)"/></marker>'
            . '<marker id="' . $uid . '_st_arrow_blue" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-edge-accent, #2563eb)"/></marker>'
            . '<marker id="' . $uid . '_st_arrow_red" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-danger-border, #dc2626)"/></marker>'
            . '<filter id="' . $uid . '_st_shadow" x="-5%" y="-5%" width="110%" height="115%"><feDropShadow dx="0" dy="1.5" stdDeviation="2" flood-color="#0f172a" flood-opacity="0.06"/></filter>'
            . '</defs>';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" class="native-diagram-svg"'
            . ' viewBox="0 0 ' . $svgW . ' ' . $svgH . '"'
            . ' role="img" aria-label="' . self::esc(self::label('diagram_title_state', $locale)) . '"'
            . ' style="max-width:' . $svgW . 'px;">'
            . $defs
            . implode('', $edgeSvgParts)
            . implode('', $nodeSvgParts)
            . implode('', $badgeSvgParts)
            . '</svg>';

        $legendHtml = '';
        if ($legendItems !== []) {
            $arrowSvg = IconHelper::render('arrow-right', ['class' => 'native-diagram-legend-arrow']);
            $itemsHtml = '';
            foreach ($legendItems as $item) {
                $itemsHtml .= '<li class="native-diagram-legend-item">'
                    . '<span class="native-diagram-legend-num">' . $item['num'] . '</span>'
                    . '<span class="native-diagram-legend-path">'
                    . '<code>' . self::esc($item['from']) . '</code>'
                    . $arrowSvg
                    . '<code>' . self::esc($item['to']) . '</code>'
                    . '</span>'
                    . '<span class="native-diagram-legend-desc">' . self::esc($item['label']) . '</span>'
                    . '</li>';
            }
            $legendHtml = '<div class="native-diagram-legend">'
                . '<div class="native-diagram-legend-title">' . self::esc(self::label('diagram_transitions', $locale)) . '</div>'
                . '<ol class="native-diagram-legend-list">' . $itemsHtml . '</ol>'
                . '</div>';
        }

        return self::wrapCard(
            'refresh',
            self::label('diagram_title_state', $locale),
            self::label('diagram_badge_svg', $locale),
            $svg,
            $legendHtml,
            false
        );
    }

    /**
     * Parst Mermaid `stateDiagram` / `stateDiagram-v2`.
     *
     * @return array{
     *   states: array<string, array{id: string, label: string, subtitle: string}>,
     *   transitions: list<array{from: string, to: string, label: string}>,
     *   hasStart: bool,
     *   hasEnd: bool,
     *   entryStates: list<string>,
     *   exitStates: list<string>
     * }
     */
    private static function parseStateDiagram(string $code): array
    {
        $rawLines = array_slice(explode("\n", trim($code)), 0, self::MAX_LINES);
        $states = [];
        $transitions = [];
        $hasStart = false;
        $hasEnd = false;
        $entryStates = [];
        $exitStates = [];

        $ensureState = static function (string $id) use (&$states): void {
            if ($id === '[*]' || isset($states[$id]) || count($states) >= self::MAX_NODES) {
                return;
            }
            $states[$id] = [
                'id'       => $id,
                'label'    => $id,
                'subtitle' => '',
            ];
        };

        foreach ($rawLines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '%%')) {
                continue;
            }
            if (preg_match('/^stateDiagram(?:-v2)?\b/i', $line) === 1) {
                continue;
            }
            if (preg_match('/^(?:direction|note|end\s+note|classDef|class|style)\b/i', $line) === 1) {
                continue;
            }

            // state "Anzeigename" as stateId
            if (preg_match('/^state\s+"([^"]+)"\s+as\s+([a-zA-Z0-9_-]+)$/i', $line, $mAlias) === 1) {
                $sid = $mAlias[2];
                $ensureState($sid);
                if (isset($states[$sid])) {
                    $states[$sid]['label'] = self::cleanMermaidText($mAlias[1]);
                }
                continue;
            }

            // Übergang: From --> To [: Label] (Bindestriche im Namen nie als Pfeil-Präfix konsumieren)
            if (preg_match('/^(\[\*\]|[a-zA-Z0-9_]+(?:-(?![->\s])[a-zA-Z0-9_]+)*)\s*(?:-->|->)\s*(\[\*\]|[a-zA-Z0-9_]+(?:-(?![->\s])[a-zA-Z0-9_]+)*)(?:\s*:\s*(.*))?$/', $line, $mTr) === 1) {
                $from = $mTr[1];
                $to = $mTr[2];
                $lbl = isset($mTr[3]) ? self::cleanMermaidText($mTr[3]) : '';

                if ($from === '[*]') {
                    $hasStart = true;
                    $ensureState($to);
                    if ($to !== '[*]' && !in_array($to, $entryStates, true)) {
                        $entryStates[] = $to;
                    }
                } elseif ($to === '[*]') {
                    $hasEnd = true;
                    $ensureState($from);
                    if (!in_array($from, $exitStates, true)) {
                        $exitStates[] = $from;
                    }
                } else {
                    $ensureState($from);
                    $ensureState($to);
                }

                if (count($transitions) < self::MAX_EDGES) {
                    $transitions[] = [
                        'from'  => $from,
                        'to'    => $to,
                        'label' => $lbl,
                    ];
                }
                continue;
            }

            // Zustandsbeschreibung: stateId : Beschreibung
            if (preg_match('/^([a-zA-Z0-9_-]+)\s*:\s*(.+)$/', $line, $mDesc) === 1) {
                $sid = $mDesc[1];
                $ensureState($sid);
                if (isset($states[$sid])) {
                    $states[$sid]['subtitle'] = self::cleanMermaidText($mDesc[2]);
                }
            }
        }

        return [
            'states'      => $states,
            'transitions' => $transitions,
            'hasStart'    => $hasStart,
            'hasEnd'      => $hasEnd,
            'entryStates' => $entryStates,
            'exitStates'  => $exitStates,
        ];
    }

    /**
     * Ermittelt den längsten azyklischen Hauptpfad (Spine) einer State Machine.
     *
     * @param list<string> $allIds
     * @param array<string, array<string, bool>> $adj
     * @param list<string> $entryStates
     * @param list<string> $exitStates
     * @param array<string, mixed> $excluded
     * @return list<string>
     */
    private static function findStateMainSpine(array $allIds, array $adj, array $entryStates, array $exitStates, array $excluded): array
    {
        $starts = array_values(array_filter($entryStates, static fn (string $id): bool => !isset($excluded[$id])));
        if ($starts === []) {
            foreach ($allIds as $id) {
                if (!isset($excluded[$id])) {
                    $starts[] = $id;
                    break;
                }
            }
        }
        $exitSet = array_flip($exitStates);

        $bestPath = [];
        $bestScore = -1;
        $maxSteps = 4000;
        $steps = 0;

        $dfs = static function (string $cur, array $path, array $visited) use (&$dfs, $adj, $excluded, $exitSet, &$bestPath, &$bestScore, &$steps, $maxSteps): void {
            if (++$steps > $maxSteps) {
                return;
            }
            $extended = false;
            foreach (array_keys($adj[$cur] ?? []) as $nxt) {
                if (isset($visited[$nxt]) || isset($excluded[$nxt])) {
                    continue;
                }
                $extended = true;
                $nextVisited = $visited;
                $nextVisited[$nxt] = true;
                $nextPath = $path;
                $nextPath[] = $nxt;
                $dfs($nxt, $nextPath, $nextVisited);
            }
            if (!$extended) {
                $score = count($path) * 10 + (isset($exitSet[$cur]) ? 5 : 0);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestPath = $path;
                }
            }
        };

        foreach ($starts as $s) {
            $dfs($s, [$s], [$s => true]);
        }

        return $bestPath;
    }

    // =========================================================================
    // 3. SEQUENCE DIAGRAM (dynamischer Parser, UTF-8, verschachtelte Blöcke & Notes)
    // =========================================================================

    /**
     * Rendert Mermaid-Sequenzdiagramme als natives, responsives und Theme-fähiges Vektor-SVG.
     */
    public static function renderSequenceDiagram(string $code, ?string $locale = null): string
    {
        $lines = array_slice(array_map('trim', explode("\n", trim($code))), 0, self::MAX_LINES);

        $participants = [];
        $events = [];
        $autonumber = false;
        $counter = 1;

        foreach ($lines as $line) {
            if ($line === '' || str_starts_with($line, '%%') || preg_match('/^sequenceDiagram\b/i', $line) === 1) {
                continue;
            }
            if (strtolower($line) === 'autonumber') {
                $autonumber = true;
                continue;
            }

            // Participant / Actor Definition
            if (preg_match('/^(actor|participant)\s+([a-zA-Z0-9_-]+)(?:\s+as\s+(.*))?$/i', $line, $m) === 1) {
                $type = strtolower($m[1]);
                $id = $m[2];
                $label = isset($m[3]) && trim($m[3]) !== '' ? self::cleanMermaidText($m[3]) : $id;
                if (count($participants) < self::MAX_NODES) {
                    $participants[$id] = [
                        'id'    => $id,
                        'type'  => $type,
                        'label' => $label,
                    ];
                }
                continue;
            }

            // Note over A,B: text | Note right of A: text | Note left of A: text
            if (preg_match('/^Note\s+(over|right of|left of)\s+([a-zA-Z0-9_,-]+)\s*:\s*(.*)$/i', $line, $mNote) === 1) {
                $targets = array_values(array_filter(array_map('trim', explode(',', $mNote[2]))));
                foreach ($targets as $tid) {
                    if (!isset($participants[$tid]) && count($participants) < self::MAX_NODES) {
                        $participants[$tid] = ['id' => $tid, 'type' => 'participant', 'label' => $tid];
                    }
                }
                if ($targets !== [] && count($events) < self::MAX_EDGES) {
                    $events[] = [
                        'type'    => 'note',
                        'pos'     => strtolower($mNote[1]),
                        'targets' => $targets,
                        'text'    => self::cleanMermaidText($mNote[3]),
                    ];
                }
                continue;
            }

            // Alt / Opt / Loop / Else / End Verzweigungen
            if (preg_match('/^(alt|opt|loop)(?:\s+(.*))?$/i', $line, $mBlk) === 1) {
                $events[] = [
                    'type'  => 'block_start',
                    'kind'  => strtolower($mBlk[1]),
                    'label' => self::cleanMermaidText($mBlk[2] ?? ''),
                ];
                continue;
            }
            if (preg_match('/^else(?:\s+(.*))?$/i', $line, $mElse) === 1) {
                $events[] = ['type' => 'block_else', 'label' => self::cleanMermaidText($mElse[1] ?? '')];
                continue;
            }
            if (preg_match('/^end$/i', $line) === 1) {
                $events[] = ['type' => 'block_end'];
                continue;
            }

            // Nachrichten: A->>B: text, A-->>B: text, A->B: text, A-->B: text (inkl. +/- Aktivierung; kein greedy '-' vor Pfeilen)
            if (preg_match('/^([a-zA-Z0-9_]+(?:-(?![->\s])[a-zA-Z0-9_]+)*)\s*(-->>|->>|-->|->|--x|-x)[+-]?\s*([a-zA-Z0-9_]+(?:-(?![->\s])[a-zA-Z0-9_]+)*)\s*:\s*(.*)$/', $line, $mMsg) === 1) {
                $from = $mMsg[1];
                $arrow = $mMsg[2];
                $to = $mMsg[3];
                $text = self::cleanMermaidText($mMsg[4]);

                if (!isset($participants[$from]) && count($participants) < self::MAX_NODES) {
                    $participants[$from] = ['id' => $from, 'type' => 'participant', 'label' => $from];
                }
                if (!isset($participants[$to]) && count($participants) < self::MAX_NODES) {
                    $participants[$to] = ['id' => $to, 'type' => 'participant', 'label' => $to];
                }

                if (isset($participants[$from], $participants[$to]) && count($events) < self::MAX_EDGES) {
                    $numPrefix = $autonumber ? ($counter++ . '. ') : '';
                    $events[] = [
                        'type'     => 'message',
                        'from'     => $from,
                        'to'       => $to,
                        'arrow'    => $arrow,
                        'isDashed' => str_starts_with($arrow, '--'),
                        'text'     => $numPrefix . $text,
                    ];
                }
            }
        }

        if (empty($participants)) {
            return self::renderGenericDiagram($code, $locale);
        }

        $uid = self::nextSvgId($code, $locale);
        $partKeys = array_keys($participants);
        $partCount = count($partKeys);
        $boxWidth = 166;
        $boxHeight = 52;
        $colSpacing = max(195, $boxWidth + 32);
        $sideMargin = 105;

        // Rechtsüberhang für Self-Calls am letzten Teilnehmer berücksichtigen
        $rightExtra = 0;
        $lastPartId = $partKeys[$partCount - 1];
        foreach ($events as $ev) {
            if ($ev['type'] === 'message' && $ev['from'] === $lastPartId && $ev['to'] === $lastPartId) {
                $rightExtra = max($rightExtra, min(260, self::estimateTextWidth($ev['text'], 9.8) + 60));
            }
        }

        $width = (int) max(900, (($partCount - 1) * $colSpacing) + ($sideMargin * 2) + $rightExtra);
        $usableSpan = max(1, $width - ($sideMargin * 2) - $rightExtra);
        $spacing = $partCount > 1 ? ($usableSpan / ($partCount - 1)) : 0.0;

        $partX = [];
        foreach ($partKeys as $idx => $id) {
            $partX[$id] = (int) round($sideMargin + ($idx * $spacing));
        }

        // Y-Positionen für Events, Notes und verschachtelte Blöcke berechnen
        $currentY = 96;
        $eventY = [];
        $blockStack = [];
        $completedBlocks = [];

        foreach ($events as $eIdx => $ev) {
            if ($ev['type'] === 'block_start') {
                $currentY += 28;
                $depth = count($blockStack);
                $blockStack[] = [
                    'startY'   => $currentY - 18,
                    'depth'    => $depth,
                    'kind'     => $ev['kind'],
                    'sections' => [
                        ['kind' => $ev['kind'], 'label' => $ev['label'], 'startY' => $currentY - 18],
                    ],
                ];
            } elseif ($ev['type'] === 'block_else') {
                $currentY += 24;
                if (!empty($blockStack)) {
                    $topIdx = count($blockStack) - 1;
                    $blockStack[$topIdx]['sections'][] = [
                        'kind'   => 'else',
                        'label'  => $ev['label'],
                        'startY' => $currentY - 10,
                    ];
                }
            } elseif ($ev['type'] === 'block_end') {
                $currentY += 16;
                if (!empty($blockStack)) {
                    $blk = array_pop($blockStack);
                    $blk['endY'] = $currentY;
                    $completedBlocks[] = $blk;
                }
            } elseif ($ev['type'] === 'note') {
                $currentY += 38;
                $eventY[$eIdx] = $currentY;
            } elseif ($ev['type'] === 'message') {
                $isSelf = $ev['from'] === $ev['to'];
                $currentY += $isSelf ? 50 : 44;
                $eventY[$eIdx] = $currentY;
            }
        }
        // Nicht geschlossene Blöcke sauber abschließen
        while (!empty($blockStack)) {
            $currentY += 14;
            $blk = array_pop($blockStack);
            $blk['endY'] = $currentY;
            $completedBlocks[] = $blk;
        }

        $bottomY = $currentY + 42;
        $totalHeight = $bottomY + $boxHeight + 20;

        $svgParts = [];

        // 1. Lebenslinien
        foreach ($participants as $id => $p) {
            $x = $partX[$id];
            $svgParts[] = '<line x1="' . $x . '" y1="70" x2="' . $x . '" y2="' . $bottomY . '"'
                . ' stroke="var(--nd-lifeline, #cbd5e1)" stroke-width="1.5" stroke-dasharray="4 4"/>';
        }

        // 2. Verschachtelte alt/opt/loop-Blöcke (äußere zuerst)
        usort($completedBlocks, static fn (array $a, array $b): int => $a['depth'] <=> $b['depth']);
        $baseMinX = min($partX) - 52;
        $baseMaxX = max($partX) + 52;

        foreach ($completedBlocks as $block) {
            $inset = (int) $block['depth'] * 10;
            $bx = $baseMinX + $inset;
            $bw = max(120, ($baseMaxX - $baseMinX) - ($inset * 2));
            $by = (int) $block['startY'];
            $bh = max(28, (int) $block['endY'] - $by);

            $blkSvg = '<g class="nd-seq-block">'
                . '<rect x="' . $bx . '" y="' . $by . '" width="' . $bw . '" height="' . $bh . '" rx="6"'
                . ' fill="var(--nd-group-bg, #f8fafc)" fill-opacity="0.72" stroke="var(--nd-group-border, #cbd5e1)" stroke-width="1.2" stroke-dasharray="4 3"/>';
            foreach ($block['sections'] as $sIdx => $sec) {
                $secY = (int) $sec['startY'];
                $badgeText = $sec['kind'] . ($sec['label'] !== '' ? ' [' . $sec['label'] . ']' : '');
                if ($sIdx > 0) {
                    $blkSvg .= '<line x1="' . $bx . '" y1="' . $secY . '" x2="' . ($bx + $bw) . '" y2="' . $secY . '"'
                        . ' stroke="var(--nd-group-border, #cbd5e1)" stroke-width="1.1" stroke-dasharray="3 3"/>';
                }
                $badgeW = min($bw - 12, self::estimateTextWidth($badgeText, 9.8) + 18);
                $blkSvg .= '<rect x="' . $bx . '" y="' . $secY . '" width="' . self::fmt($badgeW) . '" height="20" rx="3" fill="var(--nd-badge-bg, #e2e8f0)"/>'
                    . '<text x="' . ($bx + 8) . '" y="' . ($secY + 13.5) . '" font-size="9.8" font-weight="700" fill="var(--nd-text-secondary, #334155)">'
                    . self::esc($badgeText) . '</text>';
            }
            $blkSvg .= '</g>';
            $svgParts[] = $blkSvg;
        }

        // 3. Nachrichten & Notes
        foreach ($events as $eIdx => $ev) {
            if ($ev['type'] === 'note') {
                $y = $eventY[$eIdx];
                $xs = array_map(static fn (string $tid): int => $partX[$tid], $ev['targets']);
                $minX = min($xs);
                $maxX = max($xs);
                $noteW = max($maxX - $minX + 90, min(520, self::estimateTextWidth($ev['text'], 10.0) + 24));
                $noteX = (($minX + $maxX) / 2) - ($noteW / 2);
                $noteX = max(16.0, min($width - $noteW - 16.0, $noteX));
                $svgParts[] = '<g class="nd-seq-note">'
                    . '<rect x="' . self::fmt($noteX) . '" y="' . ($y - 16) . '" width="' . self::fmt($noteW) . '" height="24" rx="5"'
                    . ' fill="var(--nd-warning-bg, #fffbeb)" stroke="var(--nd-warning-border, #f59e0b)" stroke-width="1.2"/>'
                    . '<text x="' . self::fmt($noteX + ($noteW / 2)) . '" y="' . ($y - 1) . '" text-anchor="middle" font-size="9.8" font-weight="600" fill="var(--nd-warning-text, #92400e)">'
                    . self::esc($ev['text']) . '</text>'
                    . '</g>';
                continue;
            }

            if ($ev['type'] !== 'message') {
                continue;
            }
            $y = $eventY[$eIdx];
            $fromX = $partX[$ev['from']];
            $toX = $partX[$ev['to']];
            $isSelf = $ev['from'] === $ev['to'];
            $isDashed = $ev['isDashed'];
            $strokeColor = $isDashed ? 'var(--nd-edge, #64748b)' : 'var(--nd-edge-accent, #2563eb)';
            $markerId = $isDashed ? ('url(#' . $uid . '_seq-arrow-dashed)') : ('url(#' . $uid . '_seq-arrow)');
            $text = self::esc($ev['text']);
            $textW = min(430, self::estimateTextWidth($ev['text'], 10.0) + 18);

            if ($isSelf) {
                $rectX = min($width - $textW - 12, $fromX + 38);
                $svgParts[] = '<path d="M ' . $fromX . ' ' . ($y - 12) . ' L ' . ($fromX + 32) . ' ' . ($y - 12)
                    . ' L ' . ($fromX + 32) . ' ' . ($y + 10) . ' L ' . ($fromX + 3) . ' ' . ($y + 10) . '"'
                    . ' fill="none" stroke="' . $strokeColor . '" stroke-width="1.8" marker-end="' . $markerId . '"/>'
                    . '<rect x="' . self::fmt($rectX) . '" y="' . ($y - 10) . '" width="' . self::fmt($textW) . '" height="18" rx="4"'
                    . ' fill="var(--nd-pill-bg, #ffffff)" fill-opacity="0.94" stroke="var(--nd-pill-border, #e2e8f0)" stroke-width="0.9"/>'
                    . '<text x="' . self::fmt($rectX + 8) . '" y="' . ($y + 2.5) . '" font-size="9.8" font-weight="500" fill="var(--nd-text-main, #0f172a)">'
                    . $text . '</text>';
            } else {
                $dirRight = $toX > $fromX;
                $targetX = $dirRight ? ($toX - 2) : ($toX + 2);
                $midX = ($fromX + $toX) / 2;
                $pillX = max(14.0, min($width - $textW - 14.0, $midX - ($textW / 2)));
                $dashAttr = $isDashed ? ' stroke-dasharray="5 3"' : '';
                $svgParts[] = '<line x1="' . $fromX . '" y1="' . $y . '" x2="' . $targetX . '" y2="' . $y . '"'
                    . ' stroke="' . $strokeColor . '" stroke-width="1.8"' . $dashAttr . ' marker-end="' . $markerId . '"/>'
                    . '<rect x="' . self::fmt($pillX) . '" y="' . ($y - 18) . '" width="' . self::fmt($textW) . '" height="17" rx="4"'
                    . ' fill="var(--nd-pill-bg, #ffffff)" fill-opacity="0.96" stroke="var(--nd-pill-border, #e2e8f0)" stroke-width="0.9"/>'
                    . '<text x="' . self::fmt($pillX + ($textW / 2)) . '" y="' . ($y - 6) . '" text-anchor="middle" font-size="10" font-weight="500" fill="var(--nd-text-main, #0f172a)">'
                    . $text . '</text>';
            }
        }

        // 4. Teilnehmer-Köpfe (Oben & Unten) mit 2-zeiligem Umbruch für lange Klassennamen
        foreach ([14, $bottomY] as $boxY) {
            foreach ($participants as $id => $p) {
                $x = $partX[$id];
                $rectX = $x - ($boxWidth / 2);
                $isActor = $p['type'] === 'actor';
                $tone = self::nodeTone($isActor ? 'primary' : 'default');
                $wrapped = self::wrapLines($p['label'], 22, 2);

                $headSvg = '<g class="nd-seq-participant" filter="url(#' . $uid . '_seq-shadow)">'
                    . '<rect x="' . self::fmt($rectX) . '" y="' . $boxY . '" width="' . $boxWidth . '" height="' . $boxHeight . '" rx="7"'
                    . ' fill="' . $tone['bg'] . '" stroke="' . $tone['border'] . '" stroke-width="1.5"/>';

                if (count($wrapped) === 1) {
                    $headSvg .= '<text x="' . $x . '" y="' . ($boxY + 23) . '" text-anchor="middle" font-size="10.8" font-weight="700" fill="' . $tone['text'] . '">'
                        . self::esc($wrapped[0]) . '</text>';
                } else {
                    $headSvg .= '<text x="' . $x . '" y="' . ($boxY + 17) . '" text-anchor="middle" font-size="10" font-weight="700" fill="' . $tone['text'] . '">'
                        . self::esc($wrapped[0]) . '</text>'
                        . '<text x="' . $x . '" y="' . ($boxY + 30) . '" text-anchor="middle" font-size="10" font-weight="700" fill="' . $tone['text'] . '">'
                        . self::esc($wrapped[1]) . '</text>';
                }
                $headSvg .= '<text x="' . $x . '" y="' . ($boxY + 44) . '" text-anchor="middle" font-size="8.5" fill="' . $tone['subtext'] . '">'
                    . self::esc($id) . '</text></g>';
                $svgParts[] = $headSvg;
            }
        }

        $defs = '<defs>'
            . '<marker id="' . $uid . '_seq-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-edge-accent, #2563eb)"/></marker>'
            . '<marker id="' . $uid . '_seq-arrow-dashed" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="var(--nd-edge, #64748b)"/></marker>'
            . '<filter id="' . $uid . '_seq-shadow" x="-5%" y="-5%" width="110%" height="115%"><feDropShadow dx="0" dy="1.5" stdDeviation="2" flood-color="#0f172a" flood-opacity="0.06"/></filter>'
            . '</defs>';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" class="native-diagram-svg"'
            . ' viewBox="0 0 ' . $width . ' ' . $totalHeight . '"'
            . ' role="img" aria-label="' . self::esc(self::label('diagram_title_sequence', $locale)) . '"'
            . ' style="max-width:' . $width . 'px;">'
            . $defs
            . implode('', $svgParts)
            . '</svg>';

        return self::wrapCard(
            'zap',
            self::label('diagram_title_sequence', $locale),
            self::label('diagram_badge_svg', $locale),
            $svg,
            '',
            false
        );
    }

    // =========================================================================
    // 4. GENERIC FALLBACK & GEMEINSAME GRAPH-/TEXT-/FARBHILFEN
    // =========================================================================

    private static function renderGenericDiagram(string $code, ?string $locale = null): string
    {
        $body = '<pre class="native-diagram-source"><code>' . self::esc($code) . '</code></pre>';
        return self::wrapCard(
            'bar-chart',
            self::label('diagram_title_generic', $locale),
            self::label('diagram_badge_source', $locale),
            $body,
            '',
            true
        );
    }

    /**
     * Erzeugt den semantischen, Bootstrap-freien und Python-Markdown-sicheren Karten-Container
     * ohne innere Leerzeilen.
     */
    private static function wrapCard(
        string $iconName,
        string $title,
        string $badge,
        string $canvasHtml,
        string $footerHtml,
        bool $isSourceFallback
    ): string {
        $badgeClass = $isSourceFallback ? 'native-diagram-badge native-diagram-badge--source' : 'native-diagram-badge';
        $icon = IconHelper::render($iconName, ['class' => 'native-diagram-icon']);

        return '<div class="native-diagram-card">'
            . '<div class="native-diagram-header">'
            . '<span class="native-diagram-title">' . $icon . '<span>' . self::esc($title) . '</span></span>'
            . '<span class="' . $badgeClass . '">' . self::esc($badge) . '</span>'
            . '</div>'
            . '<div class="native-diagram-canvas">' . $canvasHtml . '</div>'
            . $footerHtml
            . '</div>';
    }

    /**
     * Bestimmt topologische Ränge und erkennt Rückkanten (Zyklen-Schutz via DFS-Färbung).
     *
     * @param list<string> $nodeIds
     * @param list<array<string, mixed>> $edges
     * @param array<string, array<string, mixed>> $nodes
     * @return array{0: array<string, int>, 1: array<int, bool>}
     */
    private static function assignTopologicalRanks(array $nodeIds, array $edges, array $nodes): array
    {
        $nodeSet = array_flip($nodeIds);
        $adj = [];
        foreach ($nodeIds as $id) {
            $adj[$id] = [];
        }
        foreach ($edges as $eIdx => $e) {
            if (isset($nodeSet[$e['from']], $nodeSet[$e['to']])) {
                $adj[$e['from']][] = ['to' => $e['to'], 'idx' => $eIdx];
            }
        }

        // 1. Rückkanten per DFS erkennen (0=unvisited, 1=visiting, 2=done)
        $color = [];
        $backEdges = [];
        $dfs = static function (string $u) use (&$dfs, &$color, &$backEdges, $adj): void {
            $color[$u] = 1;
            foreach ($adj[$u] as $edgeRef) {
                $v = $edgeRef['to'];
                $state = $color[$v] ?? 0;
                if ($state === 1) {
                    $backEdges[$edgeRef['idx']] = true;
                } elseif ($state === 0) {
                    $dfs($v);
                }
            }
            $color[$u] = 2;
        };

        $ordered = $nodeIds;
        usort($ordered, static fn (string $a, string $b): int => $nodes[$a]['order'] <=> $nodes[$b]['order']);
        foreach ($ordered as $id) {
            if (($color[$id] ?? 0) === 0) {
                $dfs($id);
            }
        }

        // 2. Längsten Pfad im azyklischen Teilgraphen berechnen (Kahn / Relaxation)
        $ranks = [];
        foreach ($nodeIds as $id) {
            $ranks[$id] = 0;
        }
        $maxIter = max(1, count($nodeIds));
        for ($iter = 0; $iter < $maxIter; $iter++) {
            $changed = false;
            foreach ($edges as $eIdx => $e) {
                if (isset($backEdges[$eIdx]) || !isset($nodeSet[$e['from']], $nodeSet[$e['to']])) {
                    continue;
                }
                if ($ranks[$e['to']] < $ranks[$e['from']] + 1) {
                    $ranks[$e['to']] = $ranks[$e['from']] + 1;
                    $changed = true;
                }
            }
            if (!$changed) {
                break;
            }
        }

        return [$ranks, $backEdges];
    }

    /**
     * @param list<string> $nodeIds
     * @param list<array<string, mixed>> $edges
     * @return list<list<string>>
     */
    private static function findConnectedComponents(array $nodeIds, array $edges): array
    {
        $set = array_flip($nodeIds);
        $visited = [];
        $comps = [];
        foreach ($nodeIds as $seed) {
            if (isset($visited[$seed])) {
                continue;
            }
            $comp = [];
            $queue = [$seed];
            $visited[$seed] = true;
            while (!empty($queue)) {
                $cur = array_shift($queue);
                $comp[] = $cur;
                foreach ($edges as $e) {
                    if ($e['from'] === $cur && isset($set[$e['to']]) && !isset($visited[$e['to']])) {
                        $visited[$e['to']] = true;
                        $queue[] = $e['to'];
                    } elseif ($e['to'] === $cur && isset($set[$e['from']]) && !isset($visited[$e['from']])) {
                        $visited[$e['from']] = true;
                        $queue[] = $e['from'];
                    }
                }
            }
            $comps[] = $comp;
        }
        return $comps;
    }

    /**
     * @param array<string, array<string, mixed>> $nodes
     * @param list<array<string, mixed>> $edges
     * @return array{0: array<string, int>, 1: array<string, int>}
     */
    private static function computeNodeDegrees(array $nodes, array $edges): array
    {
        $inDeg = [];
        $outDeg = [];
        foreach (array_keys($nodes) as $id) {
            $inDeg[$id] = 0;
            $outDeg[$id] = 0;
        }
        foreach ($edges as $e) {
            if (isset($outDeg[$e['from']])) {
                $outDeg[$e['from']]++;
            }
            if (isset($inDeg[$e['to']])) {
                $inDeg[$e['to']]++;
            }
        }
        return [$inDeg, $outDeg];
    }

    /**
     * @return array{w: float, h: float, lines: list<string>}
     */
    private static function measureFlowchartNode(string $label, string $shape, int $maxWidth): array
    {
        $maxChars = max(18, (int) floor(($maxWidth - 28) / 6.7));
        $lines = self::wrapLines($label, $maxChars, 6);
        $longestPx = 0.0;
        foreach ($lines as $idx => $line) {
            $longestPx = max($longestPx, self::estimateTextWidth($line, $idx === 0 ? 11.2 : 10.0));
        }

        $padX = $shape === 'diamond' ? 46.0 : 28.0;
        $padY = $shape === 'diamond' ? 28.0 : ($shape === 'cylinder' ? 26.0 : 18.0);
        $w = max(112.0, min((float) $maxWidth + ($shape === 'diamond' ? 30.0 : 0.0), $longestPx + $padX));
        $h = max($shape === 'diamond' ? 68.0 : 46.0, (count($lines) * 14.5) + $padY);

        if ($shape === 'circle') {
            $d = max(56.0, min(110.0, max($w, $h)));
            $w = $d;
            $h = $d;
        }

        return ['w' => round($w, 1), 'h' => round($h, 1), 'lines' => $lines];
    }

    /**
     * @return array{w: float, h: float}
     */
    private static function measureStateNode(string $label, string $subtitle): array
    {
        $titlePx = self::estimateTextWidth($label, 12.5);
        $subPx = $subtitle !== '' ? self::estimateTextWidth($subtitle, 9.8) : 0.0;
        $w = max(112.0, min(206.0, max($titlePx, $subPx) + 30.0));
        $h = $subtitle !== '' ? 58.0 : 50.0;
        return ['w' => round($w, 1), 'h' => $h];
    }

    /**
     * @return array{lines: list<string>, w: float, h: float}
     */
    private static function measureEdgeLabel(string $label, int $maxChars): array
    {
        if (trim($label) === '') {
            return ['lines' => [], 'w' => 0.0, 'h' => 0.0];
        }
        $lines = self::wrapLines($label, $maxChars, 3);
        $maxW = 0.0;
        foreach ($lines as $l) {
            $maxW = max($maxW, self::estimateTextWidth($l, 9.5));
        }
        return [
            'lines' => $lines,
            'w'     => round($maxW + 14.0, 1),
            'h'     => round((count($lines) * 12.0) + 6.0, 1),
        ];
    }

    /**
     * Trennt explizite `<br/>`-Zeilenumbrüche und bricht lange Zeilen sauber an Wortgrenzen um.
     *
     * @return list<string>
     */
    private static function wrapLines(string $text, int $maxChars, int $maxLines): array
    {
        $rawParts = preg_split('/<br\s*\/?>|\n/i', $text) ?: [$text];
        $lines = [];

        foreach ($rawParts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (self::utf8Len($part) <= $maxChars) {
                $lines[] = $part;
                continue;
            }
            $words = preg_split('/\s+/u', $part) ?: [$part];
            $cur = '';
            foreach ($words as $word) {
                if ($cur === '') {
                    $cur = $word;
                } elseif (self::utf8Len($cur . ' ' . $word) <= $maxChars) {
                    $cur .= ' ' . $word;
                } else {
                    $lines[] = $cur;
                    $cur = $word;
                }
            }
            if ($cur !== '') {
                $lines[] = $cur;
            }
        }

        if ($lines === []) {
            $lines = [''];
        }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lastIdx = $maxLines - 1;
            $lines[$lastIdx] = self::utf8Substr($lines[$lastIdx], 0, max(3, $maxChars - 1)) . '…';
        }
        return $lines;
    }

    private static function estimateTextWidth(string $text, float $fontSize): float
    {
        $chars = self::utf8Len($text);
        return $chars * ($fontSize * 0.59);
    }

    /**
     * UTF-8-Zeichenlänge ohne zwingende `ext-mbstring`-Abhängigkeit (z. B. minimale CI-Container).
     */
    private static function utf8Len(string $text): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text, 'UTF-8');
        }
        $count = preg_match_all('/./us', $text);
        return $count === false ? strlen($text) : $count;
    }

    private static function utf8Substr(string $text, int $start, int $length): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($text, $start, $length, 'UTF-8');
        }
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars)) {
            return substr($text, $start, $length);
        }
        return implode('', array_slice($chars, $start, $length));
    }

    /**
     * Verschiebt ein Kantenlabel leicht, falls es ein bereits platziertes Label überdeckt.
     *
     * @param list<array{x: float, y: float, w: float, h: float}> $placed
     * @return array{0: float, 1: float}
     */
    private static function nudgeLabelPosition(float $cx, float $cy, float $w, float $h, array $placed, int $maxW, int $maxH): array
    {
        $offsets = [0.0, -18.0, 18.0, -34.0, 34.0];
        foreach ($offsets as $dy) {
            $candY = max(($h / 2) + 4.0, min($maxH - ($h / 2) - 4.0, $cy + $dy));
            $candX = max(($w / 2) + 4.0, min($maxW - ($w / 2) - 4.0, $cx));
            $rx = $candX - $w / 2;
            $ry = $candY - $h / 2;
            $overlaps = false;
            foreach ($placed as $p) {
                if ($rx < ($p['x'] + $p['w'] + 4) && ($rx + $w + 4) > $p['x']
                    && $ry < ($p['y'] + $p['h'] + 2) && ($ry + $h + 2) > $p['y']) {
                    $overlaps = true;
                    break;
                }
            }
            if (!$overlaps) {
                return [$candX, $candY];
            }
        }
        return [
            max(($w / 2) + 4.0, min($maxW - ($w / 2) - 4.0, $cx)),
            max(($h / 2) + 4.0, min($maxH - ($h / 2) - 4.0, $cy)),
        ];
    }

    private static function cleanMermaidText(string $raw): string
    {
        $text = trim($raw);
        if ((str_starts_with($text, '"') && str_ends_with($text, '"'))
            || (str_starts_with($text, "'") && str_ends_with($text, "'"))) {
            if (strlen($text) >= 2) {
                $text = substr($text, 1, -1);
            }
        }
        $text = str_replace(['\\\\', '\"'], ['\\', '"'], $text);
        return trim($text);
    }

    private static function classifyFlowchartNodeRole(string $shape, int $inDeg, int $outDeg): string
    {
        if ($shape === 'diamond') {
            return 'warning';
        }
        if ($shape === 'cylinder') {
            return 'indigo';
        }
        if ($inDeg === 0 && $outDeg > 0) {
            return 'primary';
        }
        if ($outDeg === 0 && $inDeg > 0) {
            return 'success';
        }
        return 'default';
    }

    private static function isStateRejectLike(string $id): bool
    {
        return preg_match('/^(?:rejected|cancelled|canceled|aborted|failed|denied|declined)$/i', $id) === 1;
    }

    private static function classifyStateRole(string $stateId): string
    {
        $norm = strtolower($stateId);
        if (preg_match('/^(?:rejected|revoked|cancelled|canceled|aborted|failed|denied)$/', $norm) === 1) {
            return 'danger';
        }
        if (preg_match('/^(?:resolved|approved|active|transitioned|completed|done)$/', $norm) === 1) {
            return 'success';
        }
        if (preg_match('/^(?:closed|pir|pir_completed|archived)$/', $norm) === 1) {
            return 'neutral';
        }
        if (preg_match('/^(?:new|draft|declared|pending_manager|pending_owner)$/', $norm) === 1) {
            return 'primary';
        }
        if (preg_match('/^(?:assigned|assessment|stage_0_triage|known_error|scheduled|provisioning)$/', $norm) === 1) {
            return 'indigo';
        }
        if (preg_match('/(?:progress|pending|review|clarification|investigating|mitigating|implementation|testing|cab|approval)/', $norm) === 1) {
            return 'warning';
        }
        return 'default';
    }

    /**
     * @return array{bg: string, border: string, text: string, subtext: string}
     */
    private static function nodeTone(string $role): array
    {
        return match ($role) {
            'primary' => [
                'bg'      => 'var(--nd-primary-bg, #eff6ff)',
                'border'  => 'var(--nd-primary-border, #3b82f6)',
                'text'    => 'var(--nd-primary-text, #1e40af)',
                'subtext' => 'var(--nd-primary-subtext, #2563eb)',
            ],
            'indigo' => [
                'bg'      => 'var(--nd-indigo-bg, #eef2ff)',
                'border'  => 'var(--nd-indigo-border, #6366f1)',
                'text'    => 'var(--nd-indigo-text, #3730a3)',
                'subtext' => 'var(--nd-indigo-subtext, #4f46e5)',
            ],
            'warning' => [
                'bg'      => 'var(--nd-warning-bg, #fffbeb)',
                'border'  => 'var(--nd-warning-border, #f59e0b)',
                'text'    => 'var(--nd-warning-text, #92400e)',
                'subtext' => 'var(--nd-warning-subtext, #b45309)',
            ],
            'success' => [
                'bg'      => 'var(--nd-success-bg, #ecfdf5)',
                'border'  => 'var(--nd-success-border, #10b981)',
                'text'    => 'var(--nd-success-text, #065f46)',
                'subtext' => 'var(--nd-success-subtext, #059669)',
            ],
            'danger' => [
                'bg'      => 'var(--nd-danger-bg, #fef2f2)',
                'border'  => 'var(--nd-danger-border, #ef4444)',
                'text'    => 'var(--nd-danger-text, #991b1b)',
                'subtext' => 'var(--nd-danger-subtext, #dc2626)',
            ],
            'neutral' => [
                'bg'      => 'var(--nd-neutral-bg, #f8fafc)',
                'border'  => 'var(--nd-neutral-border, #64748b)',
                'text'    => 'var(--nd-text-main, #1e293b)',
                'subtext' => 'var(--nd-text-muted, #64748b)',
            ],
            default => [
                'bg'      => 'var(--nd-node-bg, #ffffff)',
                'border'  => 'var(--nd-node-border, #94a3b8)',
                'text'    => 'var(--nd-text-main, #0f172a)',
                'subtext' => 'var(--nd-text-muted, #64748b)',
            ],
        };
    }

    /**
     * @return array{bg: string, border: string, title: string}
     */
    private static function subgraphTone(int $index): array
    {
        $palette = [
            [
                'bg'     => 'var(--nd-group-bg, #f8fafc)',
                'border' => 'var(--nd-group-border, #cbd5e1)',
                'title'  => 'var(--nd-text-secondary, #334155)',
            ],
            [
                'bg'     => 'var(--nd-group-alt-bg, #f1f5f9)',
                'border' => 'var(--nd-group-border, #cbd5e1)',
                'title'  => 'var(--nd-text-secondary, #334155)',
            ],
            [
                'bg'     => 'var(--nd-success-subtle-bg, #f0fdf4)',
                'border' => 'var(--nd-success-subtle-border, #86efac)',
                'title'  => 'var(--nd-success-text, #166534)',
            ],
            [
                'bg'     => 'var(--nd-group-bg, #f8fafc)',
                'border' => 'var(--nd-group-border, #cbd5e1)',
                'title'  => 'var(--nd-text-secondary, #334155)',
            ],
            [
                'bg'     => 'var(--nd-warning-subtle-bg, #fffbeb)',
                'border' => 'var(--nd-warning-subtle-border, #fcd34d)',
                'title'  => 'var(--nd-warning-text, #92400e)',
            ],
        ];
        return $palette[$index % count($palette)];
    }

    private static function label(string $key, ?string $locale): string
    {
        $fullKey = 'common.documentation.' . $key;
        if (class_exists(Translator::class)) {
            $translated = Translator::trans($fullKey, [], $locale);
            if ($translated !== $fullKey) {
                return $translated;
            }
        }
        $lang = ($locale !== null && str_starts_with(strtolower($locale), 'en')) ? 'en' : 'de';
        return self::FALLBACK_LABELS[$lang][$key] ?? $key;
    }

    private static function nextSvgId(string $code, ?string $locale): string
    {
        self::$instanceCounter++;
        return 'nd_' . substr(hash('sha256', $code . '|' . ($locale ?? '')), 0, 8) . '_' . self::$instanceCounter;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }
}
