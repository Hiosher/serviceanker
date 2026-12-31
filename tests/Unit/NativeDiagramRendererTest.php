<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\MarkdownHelper;
use App\Core\NativeDiagramRenderer;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrationstest für den dynamischen NativeDiagramRenderer (F-131),
 * die CLI-Brücke bin/render_diagrams.php sowie die MkDocs-Portal-Einbindung.
 */
final class NativeDiagramRendererTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        LocaleRegistry::setBaseDir($this->rootDir . '/lang');
    }

    public function runAll(): void
    {
        $this->testPermissionsFlowchartRendersDynamicallyDeAndEn();
        $this->testTechnicalDocumentationSubgraphArchitectureDeAndEn();
        $this->testStateDiagramsRenderDistinctWorkflowsDeAndEn();
        $this->testSequenceDiagramAiGuidelinesAndNotes();
        $this->testAdvancedFlowchartShapesEdgesAndSubgraphAnchors();
        $this->testXssEscapingUniqueIdsAndMarkupCleanliness();
        $this->testAllRepositoryMermaidDiagramsRenderAsSvg();
        $this->testMarkdownHelperRespectsActiveLocaleContext();
        $this->testCliBridgeBatchRenderingAndFailClosedValidation();
        $this->testWorkflowsAndPrepareDocsConfigurePhpDiagramRendering();

        echo "[OK] NativeDiagramRendererTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function extractFirstMermaidBlock(string $relPath): string
    {
        $absPath = $this->rootDir . '/' . $relPath;
        if (!is_file($absPath)) {
            throw new RuntimeException("Dokument nicht gefunden: {$relPath}");
        }
        $content = (string) file_get_contents($absPath);
        if (preg_match('/```mermaid\r?\n(.*?)```/s', $content, $m) !== 1) {
            throw new RuntimeException("Kein Mermaid-Block in {$relPath} gefunden.");
        }
        return $m[1];
    }

    private function assertContains(string $haystack, string $needle, string $context): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("{$context}: Erwarteter Teilstring '{$needle}' fehlt.");
        }
        $this->assertions++;
    }

    private function assertNotContains(string $haystack, string $needle, string $context): void
    {
        if (str_contains($haystack, $needle)) {
            throw new RuntimeException("{$context}: Unerwarteter Teilstring '{$needle}' gefunden.");
        }
        $this->assertions++;
    }

    private function testPermissionsFlowchartRendersDynamicallyDeAndEn(): void
    {
        $deCode = $this->extractFirstMermaidBlock('docs/PERMISSIONS.md');
        $deHtml = NativeDiagramRenderer::render($deCode, 'de');

        $this->assertContains($deHtml, 'native-diagram-card', 'PERMISSIONS DE');
        $this->assertContains($deHtml, '<svg', 'PERMISSIONS DE');
        $this->assertContains($deHtml, 'Architektur- &amp; Ablaufdiagramm', 'PERMISSIONS DE Titel');
        $this->assertContains($deHtml, 'Natives Vektor-SVG', 'PERMISSIONS DE Badge');
        $this->assertContains($deHtml, 'Benutzer (users)', 'PERMISSIONS DE Knoten U');
        $this->assertContains($deHtml, 'Rolle (roles)', 'PERMISSIONS DE Knoten R');
        $this->assertContains($deHtml, 'Kreuztabelle (role_permissions)', 'PERMISSIONS DE Knoten RP');
        $this->assertContains($deHtml, 'Berechtigung (permissions)', 'PERMISSIONS DE Knoten P');
        $this->assertNotContains($deHtml, 'HttpsEnforcementMiddleware', 'PERMISSIONS DE darf keine feste Architektur-Vorlage zeigen');
        $this->assertNotContains($deHtml, 'native-diagram-source', 'PERMISSIONS DE kein Quellcode-Fallback');

        $enCode = $this->extractFirstMermaidBlock('docs/en/PERMISSIONS.md');
        $enHtml = NativeDiagramRenderer::render($enCode, 'en');

        $this->assertContains($enHtml, 'Architecture &amp; Flow Diagram', 'PERMISSIONS EN Titel');
        $this->assertContains($enHtml, 'Native Vector SVG', 'PERMISSIONS EN Badge');
        $this->assertContains($enHtml, 'User (users)', 'PERMISSIONS EN Knoten U');
        $this->assertContains($enHtml, 'Join Table (role_permissions)', 'PERMISSIONS EN Knoten RP');
        $this->assertContains($enHtml, 'Permission (permissions)', 'PERMISSIONS EN Knoten P');
        $this->assertNotContains($enHtml, 'Natives Vektor-SVG', 'PERMISSIONS EN darf kein deutsches Badge zeigen');
    }

    private function testTechnicalDocumentationSubgraphArchitectureDeAndEn(): void
    {
        $deCode = $this->extractFirstMermaidBlock('docs/TECHNICAL_DOCUMENTATION.md');
        $deHtml = NativeDiagramRenderer::render($deCode, 'de');

        foreach ([
            'Core Pipeline &amp; Middleware',
            'Controller Layer',
            'Service Layer (Domain Logic &amp; Transactions)',
            'Persistence Layer',
            'Background &amp; CLI Processing',
            'HttpsEnforcementMiddleware',
            'App\Core\Router',
            'Typisierte DTOs',
            'HTTP / HTTPS',
            'webhook_queue',
        ] as $needle) {
            $this->assertContains($deHtml, $needle, 'TECHNICAL_DOCUMENTATION DE');
        }

        $enCode = $this->extractFirstMermaidBlock('docs/en/TECHNICAL_DOCUMENTATION.md');
        $enHtml = NativeDiagramRenderer::render($enCode, 'en');

        $this->assertContains($enHtml, 'Architecture &amp; Flow Diagram', 'TECHNICAL_DOCUMENTATION EN Titel');
        $this->assertContains($enHtml, 'Typed DTOs', 'TECHNICAL_DOCUMENTATION EN DTOs');
        $this->assertContains($enHtml, 'Asynchronous', 'TECHNICAL_DOCUMENTATION EN MailQueue');
        $this->assertNotContains($enHtml, 'Typisierte DTOs', 'TECHNICAL_DOCUMENTATION EN darf kein deutsches Label enthalten');
    }

    private function testStateDiagramsRenderDistinctWorkflowsDeAndEn(): void
    {
        // 1. Change Management darf KEIN Ticket-Lebenszyklus-Template sein
        $chgDe = NativeDiagramRenderer::render($this->extractFirstMermaidBlock('docs/modules/user/02_change_management.md'), 'de');
        $this->assertContains($chgDe, 'Zustandsdiagramm (Lebenszyklus)', 'Change DE Titel');
        $this->assertContains($chgDe, 'cab_approval', 'Change DE Zustand');
        $this->assertContains($chgDe, 'implementation', 'Change DE Zustand');
        $this->assertContains($chgDe, 'CAB-Quorum erreicht', 'Change DE Übergangslegende');
        $this->assertNotContains($chgDe, 'PendingCustomer', 'Change DE darf kein Ticket-Status enthalten');

        $chgEn = NativeDiagramRenderer::render($this->extractFirstMermaidBlock('docs/en/modules/user/02_change_management.md'), 'en');
        $this->assertContains($chgEn, 'State Diagram (Lifecycle)', 'Change EN Titel');
        $this->assertContains($chgEn, 'Transitions', 'Change EN Legende');
        $this->assertContains($chgEn, 'CAB quorum reached', 'Change EN Übergang');

        // 2. IRM, Problem, Major Incident, App Procurement & Ticketing
        $workflowChecks = [
            ['docs/modules/user/01_ticketing.md', 'de', ['pending_approval', 'rejected', 'resolved', 'closed']],
            ['docs/modules/user/04_irm.md', 'de', ['pending_manager', 'pending_owner', 'provisioning', 'revoked']],
            ['docs/modules/user/09_problem_management.md', 'de', ['rca_in_progress', 'known_error', 'pending_change']],
            ['docs/modules/user/10_major_incidents.md', 'de', ['declared', 'investigating', 'mitigating', 'pir_completed']],
            ['docs/modules/user/13_app_procurement.md', 'de', ['stage_0_triage', 'clarification_needed', 'transitioned']],
            ['docs/en/USER_MANUAL.md', 'en', ['New', 'Assigned', 'InProgress', 'PendingCustomer', 'PendingVendor', 'Resolved', 'Closed', 'End']],
        ];

        foreach ($workflowChecks as [$path, $loc, $expectedNodes]) {
            $html = NativeDiagramRenderer::render($this->extractFirstMermaidBlock($path), $loc);
            $this->assertNotContains($html, 'native-diagram-source', "{$path} kein Fallback");
            foreach ($expectedNodes as $node) {
                $this->assertContains($html, $node, "{$path} Zustand {$node}");
            }
        }
    }

    private function testSequenceDiagramAiGuidelinesAndNotes(): void
    {
        $code = $this->extractFirstMermaidBlock('docs/ai_guidelines.md');
        $html = NativeDiagramRenderer::render($code, 'de');

        $this->assertContains($html, 'ITIL Sequenzdiagramm', 'AI Sequence Titel');
        $this->assertContains($html, 'seq-arrow', 'AI Sequence Marker-Kompatibilität');
        $this->assertContains($html, 'Bearbeiter (WebGUI)', 'AI Sequence Actor');
        $this->assertContains($html, 'OllamaClient', 'AI Sequence LLM');
        $this->assertContains($html, 'alt [KI deaktiviert oder Timeout]', 'AI Sequence Alt-Block');
        $this->assertContains($html, 'alt [Timeout oder Verbindungsfehler]', 'AI Sequence Verschachtelter Alt-Block');

        // Genau 6 Teilnehmer -> exakt 12 Teilnehmer-Köpfe (6 oben + 6 unten; Regression gegen greedy '-' wie Svc-)
        $participantBoxCount = preg_match_all('/class="nd-seq-participant"/', $html);
        if ($participantBoxCount !== 12) {
            throw new RuntimeException("Erwartet wurden 12 Teilnehmer-Köpfe (6 oben + 6 unten) für ai_guidelines.md, gefunden: {$participantBoxCount}.");
        }
        $this->assertions++;

        // Note over / opt / loop Unterstützung
        $noteSeq = "sequenceDiagram\nparticipant U as User\nparticipant S as Service\nNote over U,S: Wichtiger Hinweis\nopt Nur wenn aktiv\nU->>S: Ping\nS-->>U: Pong\nend";
        $noteHtml = NativeDiagramRenderer::render($noteSeq, 'en');
        $this->assertContains($noteHtml, 'ITIL Sequence Diagram', 'EN Sequence Titel');
        $this->assertContains($noteHtml, 'nd-seq-note', 'Note-Element gerendert');
        $this->assertContains($noteHtml, 'Wichtiger Hinweis', 'Note-Text gerendert');
        $this->assertContains($noteHtml, 'opt [Nur wenn aktiv]', 'Opt-Block gerendert');
    }

    private function testAdvancedFlowchartShapesEdgesAndSubgraphAnchors(): void
    {
        $code = <<<'MERMAID'
flowchart TD
    subgraph UI["Admin-Bereich"]
        A["Konfiguration"]
    end
    subgraph DB["Datenbank"]
        D[(MySQL 8<br/>audit_logs)]
    end
    UI -->|"Speichern"| C{"Gültig?"}
    C -- Ja --> S(["Erfolg"])
    C -.->|"Nein"| E(("Abbruch"))
    S <--> DB
MERMAID;

        $html = NativeDiagramRenderer::render($code, 'de');
        $this->assertContains($html, '<polygon', 'Diamond-Knoten');
        $this->assertContains($html, '<ellipse', 'Cylinder/DB-Knoten');
        $this->assertContains($html, '<circle', 'Circle-Knoten');
        $this->assertContains($html, 'marker-start=', 'Bidirektionale Kante');
        $this->assertContains($html, 'stroke-dasharray="5 3"', 'Gestrichelte Kante');
        $this->assertContains($html, 'Speichern', 'Pipe-Kantenlabel');
        $this->assertContains($html, 'Ja', 'Inline-Kantenlabel');
        $this->assertContains($html, 'MySQL 8', 'Mehrzeiliger DB-Text');
        $this->assertContains($html, 'audit_logs', 'Zweite Zeile nach <br/>');
    }

    private function testXssEscapingUniqueIdsAndMarkupCleanliness(): void
    {
        $xssFlow = "flowchart LR\nA[\"<script>alert(1)</script>\"] -->|\"<img src=x onerror=alert(1)>\"| B[\"' onclick='alert(1)\"]";
        $html1 = NativeDiagramRenderer::render($xssFlow, 'de');
        $html2 = NativeDiagramRenderer::render($xssFlow, 'de');

        $this->assertNotContains($html1, '<script>', 'XSS-Schutz: kein rohes <script>');
        $this->assertNotContains($html1, '<img', 'XSS-Schutz: kein rohes <img>');
        $this->assertNotContains($html1, '<foreignObject', 'XSS-Schutz: kein <foreignObject>');
        if (preg_match('/<[^>]+\bon[a-z]+\s*=/i', $html1) === 1) {
            throw new RuntimeException('XSS-Schutz: Unerlaubtes Event-Handler-Attribut auf einem HTML/SVG-Tag gefunden.');
        }
        $this->assertions++;
        $this->assertContains($html1, '&lt;script&gt;alert(1)&lt;/script&gt;', 'XSS-Payload sauber escaped');
        $this->assertContains($html1, '&lt;img src=x', 'XSS-IMG-Tag sauber als Text escaped');

        // Eindeutige Marker-IDs bei Mehrfach-Rendering desselben Diagramms
        preg_match('/id="(nd_[^"]+_arrow)"/', $html1, $m1);
        preg_match('/id="(nd_[^"]+_arrow)"/', $html2, $m2);
        if (empty($m1[1]) || empty($m2[1]) || $m1[1] === $m2[1]) {
            throw new RuntimeException('SVG-Marker-IDs müssen pro Render-Instanz eindeutig sein.');
        }
        $this->assertions++;

        // Keine Bootstrap-Utility-Klassen und keine doppelten Leerzeilen (Python-Markdown-Schutz)
        foreach (['d-flex', 'justify-content-between', 'bg-white', 'badge-success', "\n\n"] as $forbidden) {
            $this->assertNotContains($html1, $forbidden, 'Sauberes HTML ohne Bootstrap/Leerzeilen');
        }
    }

    private function testAllRepositoryMermaidDiagramsRenderAsSvg(): void
    {
        $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->rootDir . '/docs'));
        $total = 0;

        foreach ($iter as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo || !$fileInfo->isFile() || $fileInfo->getExtension() !== 'md') {
                continue;
            }
            $rel = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($this->rootDir) + 1));
            $locale = str_starts_with($rel, 'docs/en/') ? 'en' : 'de';
            $content = (string) file_get_contents($fileInfo->getPathname());

            if (preg_match_all('/```mermaid\r?\n(.*?)```/s', $content, $matches)) {
                foreach ($matches[1] as $idx => $block) {
                    $total++;
                    $html = NativeDiagramRenderer::render($block, $locale);
                    if (!str_contains($html, '<svg') || str_contains($html, 'native-diagram-source')) {
                        throw new RuntimeException("Mermaid-Block #{$idx} in {$rel} wurde nicht als SVG gerendert.");
                    }
                    if (str_contains($html, "\n\n")) {
                        throw new RuntimeException("Mermaid-Block #{$idx} in {$rel} enthält doppelte Leerzeilen (MkDocs-Risiko).");
                    }
                }
            }
        }

        if ($total < 20) {
            throw new RuntimeException("Unerwartet wenige Mermaid-Diagramme in docs/ gefunden ({$total}).");
        }
        $this->assertions++;
    }

    private function testMarkdownHelperRespectsActiveLocaleContext(): void
    {
        $md = "```mermaid\nflowchart LR\nA[\"Start\"] --> B[\"Ziel\"]\n```";
        $deHtml = LocaleContext::runWithLocale('de', static fn (): string => MarkdownHelper::render($md));
        $enHtml = LocaleContext::runWithLocale('en', static fn (): string => MarkdownHelper::render($md));

        $this->assertContains($deHtml, 'Natives Vektor-SVG', 'MarkdownHelper DE Locale');
        $this->assertContains($enHtml, 'Native Vector SVG', 'MarkdownHelper EN Locale');
    }

    private function testCliBridgeBatchRenderingAndFailClosedValidation(): void
    {
        $cliPath = $this->rootDir . '/bin/render_diagrams.php';
        if (!is_file($cliPath)) {
            throw new RuntimeException('bin/render_diagrams.php existiert nicht.');
        }
        $cliSrc = (string) file_get_contents($cliPath);
        $this->assertContains($cliSrc, 'CliGuard::assertCli()', 'CLI-SAPI-Guard in bin/render_diagrams.php');

        $runCli = function (string $stdinPayload) use ($cliPath): array {
            $proc = proc_open(
                [PHP_BINARY, $cliPath],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                $this->rootDir
            );
            if (!is_resource($proc)) {
                throw new RuntimeException('proc_open für bin/render_diagrams.php fehlgeschlagen.');
            }
            fwrite($pipes[0], $stdinPayload);
            fclose($pipes[0]);
            $stdout = (string) stream_get_contents($pipes[1]);
            $stderr = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($proc);
            return [$exitCode, $stdout, $stderr];
        };

        // 1. Gültiger zweisprachiger Batch
        $payload = json_encode([
            'locale' => 'de',
            'items'  => [
                ['id' => 'de_0', 'code' => $this->extractFirstMermaidBlock('docs/PERMISSIONS.md'), 'locale' => 'de'],
                ['id' => 'en_0', 'code' => $this->extractFirstMermaidBlock('docs/en/PERMISSIONS.md'), 'locale' => 'en'],
            ],
        ], JSON_THROW_ON_ERROR);

        [$exit, $stdout, $stderr] = $runCli($payload);
        if ($exit !== 0) {
            throw new RuntimeException("bin/render_diagrams.php scheiterte bei gültigem Batch: {$stderr}");
        }
        $this->assertions++;

        $decoded = json_decode($stdout, true, 16, JSON_THROW_ON_ERROR);
        if (($decoded['results']['de_0']['renderedAsSvg'] ?? false) !== true
            || ($decoded['results']['en_0']['renderedAsSvg'] ?? false) !== true) {
            throw new RuntimeException('bin/render_diagrams.php meldete renderedAsSvg !== true.');
        }
        $this->assertions++;
        $this->assertContains((string) $decoded['results']['de_0']['html'], 'Benutzer (users)', 'CLI DE Ergebnis');
        $this->assertContains((string) $decoded['results']['en_0']['html'], 'Native Vector SVG', 'CLI EN Ergebnis');

        // 2. Fail-Closed bei ungültigem JSON & fehlendem items-Feld
        foreach (['', '{invalid', '{"locale":"de"}'] as $badInput) {
            [$badExit] = $runCli($badInput);
            if ($badExit === 0) {
                throw new RuntimeException("bin/render_diagrams.php akzeptierte ungültige Eingabe '{$badInput}'.");
            }
            $this->assertions++;
        }
    }

    private function testWorkflowsAndPrepareDocsConfigurePhpDiagramRendering(): void
    {
        $pagesWf = (string) file_get_contents($this->rootDir . '/.github/workflows/pages.yml');
        $this->assertContains($pagesWf, 'shivammathur/setup-php@', 'pages.yml richtet PHP SHA-gepinnt ein');
        $this->assertContains($pagesWf, 'app/Core/NativeDiagramRenderer.php', 'pages.yml triggert bei Renderer-Änderung');
        $this->assertContains($pagesWf, 'bin/render_diagrams.php', 'pages.yml triggert bei CLI-Änderung');

        $docCheckWf = (string) file_get_contents($this->rootDir . '/.github/workflows/documentation-check.yml');
        if (substr_count($docCheckWf, 'shivammathur/setup-php@') < 2) {
            throw new RuntimeException('documentation-check.yml muss PHP auch im Job verify-mkdocs-site SHA-gepinnt einrichten.');
        }
        $this->assertions++;

        $preparePy = (string) file_get_contents($this->rootDir . '/website/prepare_docs.py');
        $this->assertContains($preparePy, 'render_staged_diagrams', 'prepare_docs.py rendert Diagramme');
        $this->assertContains($preparePy, 'bin', 'prepare_docs.py referenziert CLI-Brücke');
        $this->assertContains($preparePy, 'render_diagrams.php', 'prepare_docs.py nutzt bin/render_diagrams.php');
    }
}
