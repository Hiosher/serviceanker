<?php
declare(strict_types=1);

/**
 * ServiceAnker – FolderTree Generator
 *
 * Generiert die vollständige, strukturierte und annotierte Verzeichnis- und
 * Dateistruktur des Repositories in docs/FolderTree.md.
 *
 * Verwendung:
 *   php bin/generate_folder_tree.php          # Aktualisiert docs/FolderTree.md
 *   php bin/generate_folder_tree.php --check  # Prüft, ob docs/FolderTree.md aktuell ist (Exit 0 oder 1)
 *   php bin/generate_folder_tree.php --print  # Gibt den generierten Baum auf stdout aus
 */

require_once dirname(__DIR__) . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();

final class FolderTreeGenerator
{
    private string $rootDir;
    private string $targetFile;

    /**
     * @var array<string, string> Semantische Beschreibungen für Verzeichnisse und wichtige Dateien
     */
    private array $annotations = [
        '' => 'Repository-Root',
        '.agents' => 'Regeln und Definitionen für KI-Coding-Agenten',
        '.agents/rules' => 'Verbindliche Richtlinien für LLM-Agenten',
        '.agents/rules/documentation_maintenance.md' => 'Synchronisations- & Documentation-as-Code-Regel',
        '.agents/rules/gui_guidelines.md' => 'Verbindliche GUI-, View- & Link-Escaping-Richtlinie',
        '.agents/rules/security_guidelines.md' => 'Verbindliche Security- & Hardening-Invarianten',
        '.dockerignore' => 'Ausschlussregeln für Docker-Build-Kontexte',
        '.env.example' => 'Vorlage für Umgebungsvariablen (im Git)',
        '.gitattributes' => 'Git-Attribute (Line-Endings, Diff-Verhalten)',
        '.githooks' => 'Automatisierte Git-Hooks (Pre-Commit-Validierung)',
        '.githooks/pre-commit' => 'Pre-Commit-Hook: Prüft und synchronisiert Dokumentation',
        '.github' => 'GitHub-Workflows, Templates und CI/CD-Pipelines',
        '.github/ISSUE_TEMPLATE' => 'Strukturierte GitHub-Issue-Formulare (Bug-Report, Feature-Vorschlag)',
        '.github/PULL_REQUEST_TEMPLATE.md' => 'Verbindliche Pull-Request-Vorlage inkl. DCO- & CI-Checkliste',
        '.github/workflows' => 'CI-Automatisierungen (Testing, Doku-Prüfung, DCO)',
        '.github/workflows/dco-check.yml' => 'CI-Prüfung auf Developer Certificate of Origin (Signed-off-by)',
        '.github/workflows/demo-reset.yml' => 'Geplanter täglicher Demo-Reset via Token-Endpunkt (demo.serviceanker.org)',
        '.github/workflows/documentation-check.yml' => 'CI-Prüfung für Documentation-as-Code, GUI- & Security-Tests',
        '.github/workflows/pages.yml' => 'GitHub-Pages-Build & -Deployment für serviceanker.org (MkDocs Material)',
        '.gitignore' => 'Ausschlussregeln für Git (Secrets, Runtime-Logs)',
        'AGENTS.md' => 'Richtlinien für KI-Agenten & Entwickler',
        'CHANGELOG.md' => 'Chronologische Release- & Änderungshistorie (Keep a Changelog)',
        'CODE_OF_CONDUCT.md' => 'Verhaltenskodex für die Community (Contributor Covenant)',
        'CONTRIBUTING.md' => 'Leitfaden für Community-Beiträge, DCO & Qualitäts-Checks',
        'Dockerfile' => 'Container-Build (PHP 8.4, Apache, FOSS-Basis & optionales MS-SQL-Opt-in)',
        'GEMINI.md' => 'Kompakte Projekt- und Architekturregeln für KI-Assistenten',
        'LICENSE' => 'GNU Affero General Public License v3.0 or later (AGPL-3.0-or-later)',
        'README.md' => 'Open-Source-Projektüberblick, Schnellstart & Lizenzhinweise',
        'SECURITY.md' => 'Sicherheitsrichtlinie & Responsible Disclosure (GitHub Advisories)',
        'THIRD_PARTY_NOTICES.md' => 'Drittanbieter-Attribution (SVG-Icons) & Hinweise zu optionalen Komponenten',
        'VERSION' => 'Zentrale SemVer-Projektversion (Single Source of Truth für App & Dokumentation)',
        'deploy.bat' => 'Deployment-Hilfsskript für Windows-Umgebungen',
        'deploy.ps1' => 'PowerShell-basiertes Deployment-Skript',
        'deploy.sh' => 'Produktions-Deployment-Skript für Linux/Unix',
        'docker-compose.yml' => 'Lokale Entwicklungsumgebung (App, MySQL 8.4, Mailpit)',
        'docker-compose.prod.yml' => 'Produktions-Compose-Setup mit Härtung',
        'docker-compose.snap.yml' => 'Optionales Opt-in-Kompatibilitäts-Override für Ubuntu Snap-Docker (ohne no-new-privileges)',
        'mkdocs.yml' => 'MkDocs-Material-Konfiguration für das Projektportal (serviceanker.org)',
        'website' => 'Projekt-Website & GitHub-Pages-Quellen (DE/EN-Landingpage, Impressum, Datenschutz)',
        'website/prepare_docs.py' => 'Staging-Skript zur Bündelung von Website & kuratierten Handbüchern für MkDocs',

        'app' => 'Gesamter PHP-Anwendungscode (Namespace: App\\)',
        'app/Config' => 'Konfigurationsdateien (App, Datenbank, Routen)',
        'app/Config/app.php' => 'App-Name, Zeitzone, Debug-Flags',
        'app/Config/database.php' => 'PDO-Datenbankkonfiguration aus .env',
        'app/Config/routes.php' => 'Zentrale Definition aller HTTP- & API-Routen',
        'app/Controllers' => 'Controller (Request-Handling, Service-Aufrufe, HTML/JSON)',
        'app/Controllers/AppearanceController.php' => 'CSP-konforme, Read-Only-fähige Auslieferung von storage/appearance/custom-scheme.css',
        'app/Controllers/Admin' => 'Admin-spezifische Controller für Systemverwaltung',
        'app/Controllers/Api' => 'API- & Fetch-Endpunkte (JSON-Responses)',
        'app/Controllers/Irm' => 'Identity & Role Management (IRM) Controller',
        'app/Core' => 'Mini-Framework / Infrastruktur (Container, Router, View, DB)',
        'app/Core/AppVersion.php' => 'Zentrale SemVer-Versionsquelle (liest VERSION)',
        'app/Core/DocumentationHeaderValidator.php' => 'Validator & Synchronisations-Helper für das 4-Zeilen-Doku-Kopfbereich-Schema',
        'app/DTOs' => 'Typisierte Datentransferobjekte (readonly classes)',
        'app/Enums' => 'PHP 8.2+ Native Backed Enums (Domänenzustände)',
        'app/Events' => 'Event-Klassen für Observer-Pattern',
        'app/Events/Contracts' => 'Event-Interfaces',
        'app/Events/Listeners' => 'Synchrone & asynchrone Event-Listener',
        'app/Exceptions' => 'Domänenspezifische Fehlerklassen',
        'app/Middleware' => 'HTTP-Middleware (Auth, Csrf, Rbac, Maintenance)',
        'app/Models' => 'Fachdatenobjekte & Entitäten (kein SQL, kein PDO)',
        'app/Repositories' => 'PDO-Persistenzschicht (Prepared Statements, kein SQL in Controllern)',
        'app/Services' => 'ITIL-Geschäftslogik & Transaktionshoheit (Services)',
        'app/Services/Contracts' => 'Service-Interfaces & Verträge',
        'app/Services/ImportExport' => 'Domänen-spezifische Import/Export-Handler',
        'app/Services/Llm' => 'LLM-Clients & KI-Integration (Ollama)',

        'bin' => 'Wartungs-, Test- & Dokumentationsskripte',
        'bin/generate_folder_tree.php' => 'Automatisierter FolderTree-Generator',
        'bin/install-hooks.sh' => 'Aktiviert Git-Pre-Commit-Hooks lokal',
        'bin/render_diagrams.php' => 'CLI-Batch-Brücke zum nativen SVG-Rendering von Mermaid-Diagrammen (MkDocs / serviceanker.org)',
        'bin/serviceanker-linux-sbom.sh' => 'Abhängigkeitsfreier POSIX-sh Linux-SBOM-Generator & API-Push-Client (CycloneDX 1.5, dpkg/rpm/apk)',
        'bin/sync_doc_version.php' => 'Synchronisiert Versionszeilen aller verwalteten DE/EN-Dokumente mit VERSION',
        'bin/test.php' => 'CLI-Test-Runner für PHP-Unit-Tests',
        'bin/verify_docs.php' => 'Documentation-as-Code Integritätsprüfer',
        'bin/worker.php' => 'Hintergrund-Worker für asynchrone Tasks',

        'cli' => 'Konsolenskripte & Cronjob-Worker (CLI-Ausführung)',
        'cli/migrate.php' => 'Führt neue SQL-Migrationen transaktional aus',
        'cli/seed.php' => 'Spielt Basis-Rollen und Test-User ein',

        'database' => 'Datenbank-Versionierung & Seeds',
        'database/migrations' => 'Chronologisch nummerierte SQL-Migrationen',
        'database/seeds' => 'Initiale Stammdaten & Entwicklungs-Testdaten',

        'docker' => 'Docker-Konfigurationen (Nginx, PHP, MariaDB)',

        'docs' => 'Projektdokumentation im Repository',
        'docs/ADMIN_MANUAL.md' => 'Administrator-Handbuch für Betrieb & Konfiguration',
        'docs/FolderTree.md' => 'Automatisierte Projekt- und Verzeichnisstruktur',
        'docs/PERMISSIONS.md' => 'Detaillierte Referenz aller RBAC-Berechtigungen & Rollen',
        'docs/TECHNICAL_DOCUMENTATION.md' => 'Technische Gesamtdokumentation (Master-Referenz)',
        'docs/USER_MANUAL.md' => 'Benutzer-Handbuch (Gesamtreferenz & Modul-Übersicht)',
        'docs/user_manual' => 'Modulare Benutzer-Handbücher nach Rollen & Zielgruppen',
        'docs/user_manual/01_requester_guide.md' => 'Leitfaden für Endanwender & Ticketersteller (Self-Service)',
        'docs/user_manual/02_agent_guide.md' => 'Handbuch für Ticketbearbeiter & Support-Teams (Desk & Agents)',
        'docs/user_manual/03_approver_guide.md' => 'Leitfaden für Freigabeberechtigte & Manager (Approver / CAB)',
        'docs/user_manual/04_itil_specialist_guide.md' => 'Handbuch für ITIL-Spezialisten & Revisoren (ECM, MIM, Problem, CMDB & SAM)',
        'docs/ai_guidelines.md' => 'KI- & LLM-Governance-Leitplanken',
        'docs/architecture_decisions.md' => 'Architecture Decision Records (ADRs)',
        'docs/features' => 'Modulare Feature-Spezifikationen (F-001 bis F-028)',
        'docs/gui_guidelines.md' => 'GUI Design- & Gestaltungsrichtlinien',
        'docs/hardening.md' => 'Sicherheits- & Produktionshärtungsleitfaden',
        'docs/roadmap.md' => 'Produkt-Roadmap & Status geplanter Features',
        'docs/specifications_v3.md' => 'Historische V3-Basis-Spezifikation',

        'public' => 'DOCUMENT ROOT des Webservers (einziger öffentlich erreichbarer Ordner)',
        'public/.htaccess' => 'Apache URL-Rewriting auf index.php',
        'public/index.php' => 'Front-Controller (Einstiegspunkt für HTTP-Requests)',
        'public/assets' => 'Statische Web-Assets (CSS, JS, Icons)',

        'storage' => 'Dateispeicher (außerhalb des Document Roots)',
        'storage/attachments' => 'Sichere Ticket-Dateianhänge (nicht öffentlich)',
        'storage/exports' => 'Temporäre CSV/PDF-Exporte',
        'storage/logs' => 'Applikations- & Cronjob-Logs',

        'tests' => 'Automatisierte Tests',
        'tests/Unit' => 'Unit-Tests für ITIL-Logik & Dokumentationsintegrität',

        'views' => 'Serverseitige HTML-Templates (PHP Views)',
        'views/admin' => 'Admin-Oberflächen & Verwaltungstemplates',
        'views/layouts' => 'Basis-Layouts (App, Guest, Portal)',
        'views/partials' => 'Wiederverwendbare UI-Komponenten & Partials',
    ];

    /**
     * @var list<string> Auszuschließende Verzeichnisse oder Dateinamen (zusätzlich zu .gitignore)
     */
    private array $ignoredNames = [
        '.git',
        '.env', // Enthält Secrets
        '.help_local',
        '.vscode',
        '.idea',
        '.DS_Store',
        'Thumbs.db',
        '.phpunit.cache',
        '.phpunit.result.cache',
        'maintenance.flag',
        'site',
        'site_src',
        'var',
        'storage_nobody',
        'vendor',
        'node_modules',
        'GEMINI.md',
        'serviceanker_grants.sql',
    ];

    public function __construct(string $rootDir)
    {
        $this->rootDir = rtrim($rootDir, '/');
        $this->targetFile = $this->rootDir . '/docs/FolderTree.md';
    }

    public function generate(): string
    {
        $lines = [];
        $lines[] = '# ServiceAnker – Projekt- und Verzeichnisstruktur (FolderTree)';
        $lines[] = '';
        $lines[] = '> [!NOTE] Automatisch generierte Dokumentation';
        $lines[] = '> Diese Datei bildet die vollständige Verzeichnis- und Dateistruktur des Repositories ab.';
        $lines[] = '> Sie wird automatisiert über `php bin/generate_folder_tree.php` gepflegt und über `php bin/verify_docs.php` sowie Pre-Commit-Hooks auf Konsistenz geprüft.';
        $lines[] = '';
        $lines[] = '```text';
        $lines[] = 'serviceanker/                       # Repository-Root';
        $lines[] = '│';

        // Primärquelle im Git-Repository: respektiert .gitignore, .git/info/exclude & globale Ignores
        // 1:1 wie im CI-Checkout und verhindert lokale Drift (z. B. .help_local, .env.*, site/).
        $gitPaths = $this->loadGitVisiblePaths();
        if ($gitPaths !== null) {
            $treeLines = $this->renderTreeNodes($this->buildTreeFromPaths($gitPaths), '', '');
        } else {
            $treeLines = $this->scanDirectory($this->rootDir, '');
        }

        foreach ($treeLines as $treeLine) {
            $lines[] = $treeLine;
        }

        $lines[] = '```';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * Ermittelt alle nicht-ignorierten Dateien über Git (getrackte + neue nicht-ignorierte Dateien),
     * damit lokal vorhandene .gitignore-Artefakte niemals vom CI-Checkout abweichen.
     *
     * @return list<string>|null null, wenn kein Git-Repository oder kein git-Binary verfügbar ist
     */
    private function loadGitVisiblePaths(): ?array
    {
        $gitMarker = $this->rootDir . '/.git';
        if ((!is_dir($gitMarker) && !is_file($gitMarker)) || !function_exists('proc_open')) {
            return null;
        }

        $cmd = [
            'git',
            '-c',
            'safe.directory=' . $this->rootDir,
            '-C',
            $this->rootDir,
            'ls-files',
            '--cached',
            '--others',
            '--exclude-standard',
            '-z',
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) {
            return null;
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        if ($exitCode !== 0 || !is_string($stdout)) {
            return null;
        }

        $rawPaths = explode("\0", $stdout);
        $validPaths = [];

        foreach ($rawPaths as $rawPath) {
            if ($rawPath === '') {
                continue;
            }

            $relPath = ltrim(str_replace('\\', '/', $rawPath), '/');
            if ($relPath === '') {
                continue;
            }

            $fullPath = $this->rootDir . '/' . $relPath;
            if (!file_exists($fullPath) && !is_link($fullPath)) {
                continue;
            }

            if ($this->shouldExcludeRelativePath($relPath, false)) {
                continue;
            }

            $validPaths[$relPath] = true;
        }

        return array_keys($validPaths);
    }

    /**
     * @param list<string> $paths
     * @return array<string, mixed>
     */
    private function buildTreeFromPaths(array $paths): array
    {
        $tree = [];

        foreach ($paths as $relPath) {
            $segments = explode('/', $relPath);
            $lastIdx = count($segments) - 1;
            $cursor = &$tree;

            foreach ($segments as $idx => $segment) {
                if ($idx === $lastIdx) {
                    if (!isset($cursor[$segment])) {
                        $cursor[$segment] = null;
                    }
                } else {
                    if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                        $cursor[$segment] = [];
                    }
                    $cursor = &$cursor[$segment];
                }
            }
            unset($cursor);
        }

        return $tree;
    }

    /**
     * @param array<string, mixed> $nodes
     * @return list<string>
     */
    private function renderTreeNodes(array $nodes, string $relParent, string $prefix): array
    {
        $items = $this->sortItems(array_keys($nodes));
        $result = [];
        $count = count($items);
        $idx = 0;

        foreach ($items as $item) {
            $idx++;
            $isLast = ($idx === $count);
            $children = $nodes[$item];
            $isDir = is_array($children);
            $relPath = $relParent === '' ? $item : $relParent . '/' . $item;

            $connector = $isLast ? '└── ' : '├── ';
            $subPrefix = $isLast ? '    ' : '│   ';

            $itemDisplay = $item . ($isDir ? '/' : '');
            $rawLine = $prefix . $connector . $itemDisplay;

            $comment = $this->annotations[$relPath] ?? null;
            if ($comment !== null) {
                $rawLine = $this->padWithComment($rawLine, $comment);
            }

            $result[] = $rawLine;

            if ($isDir) {
                foreach ($this->renderTreeNodes($children, $relPath, $prefix . $subPrefix) as $subLine) {
                    $result[] = $subLine;
                }
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function scanDirectory(string $dir, string $prefix): array
    {
        $entries = scandir($dir);
        if ($entries === false) {
            return [];
        }

        $items = [];
        $relParent = trim(substr($dir, strlen($this->rootDir)), '/');

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $candidatePath = $dir . '/' . $entry;
            $relPath = $relParent === '' ? $entry : $relParent . '/' . $entry;
            $isDir = is_dir($candidatePath);

            if ($this->shouldExcludeRelativePath($relPath, $isDir)) {
                continue;
            }

            // In storage nur getrackte Struktur-Verzeichnisse (mit .gitkeep) und .gitkeep auflisten,
            // damit lokal durch Docker/Runtime erzeugte Ordner (z. B. storage/uploads/changes) nicht mit CI divergieren
            if ($isDir && ($relParent === 'storage' || str_starts_with($relParent, 'storage/'))) {
                if (!$this->directoryContainsGitkeep($candidatePath)) {
                    continue;
                }
            }

            $items[] = $entry;
        }

        $items = $this->sortItems($items);

        $result = [];
        $count = count($items);
        $idx = 0;

        foreach ($items as $item) {
            $idx++;
            $isLast = ($idx === $count);
            $fullPath = $dir . '/' . $item;
            $relPath = trim(substr($fullPath, strlen($this->rootDir)), '/');
            $isDir = is_dir($fullPath);

            $connector = $isLast ? '└── ' : '├── ';
            $subPrefix = $isLast ? '    ' : '│   ';

            $itemDisplay = $item . ($isDir ? '/' : '');
            $rawLine = $prefix . $connector . $itemDisplay;

            // Annotation anfügen falls vorhanden
            $comment = $this->annotations[$relPath] ?? null;
            if ($comment !== null) {
                $rawLine = $this->padWithComment($rawLine, $comment);
            }

            $result[] = $rawLine;

            if ($isDir) {
                $subLines = $this->scanDirectory($fullPath, $prefix . $subPrefix);
                foreach ($subLines as $subLine) {
                    $result[] = $subLine;
                }
            }
        }

        return $result;
    }

    private function shouldExcludeRelativePath(string $relPath, bool $isDir): bool
    {
        $segments = explode('/', $relPath);
        foreach ($segments as $segment) {
            if (in_array($segment, $this->ignoredNames, true)) {
                return true;
            }
        }

        $basename = $segments[count($segments) - 1];

        // Lokale .env.*-Varianten (außer .env.example), Editor-Swaps & Laufzeit-Flags auch im Fallback ausschließen
        if (str_starts_with($basename, '.env.') && $basename !== '.env.example') {
            return true;
        }
        if (
            str_ends_with($basename, '.swp')
            || str_ends_with($basename, '.swo')
            || str_ends_with($basename, '~')
            || str_ends_with($basename, '.flag')
        ) {
            return true;
        }

        // Defense-in-Depth für storage/: ausschließlich .gitkeep-Dateien abbilden
        if (!$isDir && $segments[0] === 'storage' && $basename !== '.gitkeep') {
            return true;
        }

        return false;
    }

    /**
     * Deterministische natürliche Sortierung (unabhängig von Filesystem- oder Git-Reihenfolge).
     *
     * @param list<string> $items
     * @return list<string>
     */
    private function sortItems(array $items): array
    {
        usort(
            $items,
            static fn(string $a, string $b): int => strnatcasecmp($a, $b) ?: strcmp($a, $b)
        );

        return $items;
    }

    private function directoryContainsGitkeep(string $dir): bool
    {
        if (is_file($dir . '/.gitkeep')) {
            return true;
        }

        $entries = @scandir($dir);
        if ($entries === false) {
            return false;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $dir . '/' . $entry;
            if (is_dir($child) && $this->directoryContainsGitkeep($child)) {
                return true;
            }
        }

        return false;
    }

    private function padWithComment(string $line, string $comment): string
    {
        // Visuelle Zeichenbreite für UTF-8 berechnen
        $charCount = preg_match_all('/./u', $line);
        if ($charCount === false) {
            $charCount = strlen($line);
        }

        $targetCol = 44;
        $padding = max(2, $targetCol - $charCount);

        return $line . str_repeat(' ', $padding) . '# ' . $comment;
    }

    public function write(): bool
    {
        $existed = file_exists($this->targetFile);
        $content = $this->generate();
        if (file_put_contents($this->targetFile, $content) === false) {
            return false;
        }
        if (!$existed) {
            return file_put_contents($this->targetFile, $this->generate()) !== false;
        }

        return true;
    }

    public function isUpToDate(): bool
    {
        if (!file_exists($this->targetFile)) {
            return false;
        }

        $current = (string) file_get_contents($this->targetFile);
        $generated = $this->generate();

        // Normalisiere Zeilenenden für verlässlichen Vergleich
        $normalize = static fn(string $s) => str_replace("\r\n", "\n", trim($s));

        return $normalize($current) === $normalize($generated);
    }

    /**
     * Liefert eine kompakte Zeilen-Differenz für präzise CI-Fehlermeldungen.
     *
     * @return list<string>
     */
    public function getDiffSummary(int $maxLines = 15): array
    {
        if (!file_exists($this->targetFile)) {
            return ['docs/FolderTree.md fehlt.'];
        }

        $normalize = static fn(string $s): array => explode("\n", str_replace("\r\n", "\n", trim($s)));
        $currentLines = $normalize((string) file_get_contents($this->targetFile));
        $generatedLines = $normalize($this->generate());

        $currentCounts = array_count_values($currentLines);
        $generatedCounts = array_count_values($generatedLines);

        $diffs = [];
        foreach ($currentLines as $line) {
            if (($generatedCounts[$line] ?? 0) > 0) {
                $generatedCounts[$line]--;
                continue;
            }
            $diffs[] = 'Nur in docs/FolderTree.md: ' . $line;
            if (count($diffs) >= $maxLines) {
                return $diffs;
            }
        }

        foreach ($generatedLines as $line) {
            if (($currentCounts[$line] ?? 0) > 0) {
                $currentCounts[$line]--;
                continue;
            }
            $diffs[] = 'Fehlt in docs/FolderTree.md: ' . $line;
            if (count($diffs) >= $maxLines) {
                return $diffs;
            }
        }

        if ($diffs === [] && $currentLines !== $generatedLines) {
            $limit = min(count($currentLines), count($generatedLines));
            for ($i = 0; $i < $limit; $i++) {
                if ($currentLines[$i] !== $generatedLines[$i]) {
                    $lineNo = $i + 1;
                    $diffs[] = "Abweichende Reihenfolge ab Zeile {$lineNo}: '{$currentLines[$i]}' vs. '{$generatedLines[$i]}'";
                    break;
                }
            }
        }

        return $diffs;
    }
}

// CLI Execution
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $rootDir = dirname(__DIR__);
    $generator = new FolderTreeGenerator($rootDir);

    $action = $argv[1] ?? '--write';

    if ($action === '--check') {
        if ($generator->isUpToDate()) {
            echo "[OK] docs/FolderTree.md ist auf dem neuesten Stand." . PHP_EOL;
            exit(0);
        } else {
            echo "[FAIL] docs/FolderTree.md ist veraltet! Führe 'php bin/generate_folder_tree.php' aus." . PHP_EOL;
            foreach ($generator->getDiffSummary() as $diffLine) {
                echo "  - " . $diffLine . PHP_EOL;
            }
            exit(1);
        }
    }

    if ($action === '--print') {
        echo $generator->generate();
        exit(0);
    }

    // Default: Schreiben
    if ($generator->write()) {
        echo "[OK] docs/FolderTree.md wurde erfolgreich aktualisiert!" . PHP_EOL;
        exit(0);
    } else {
        echo "[FAIL] Fehler beim Schreiben von docs/FolderTree.md!" . PHP_EOL;
        exit(1);
    }
}
