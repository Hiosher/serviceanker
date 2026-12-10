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
     * @var list<string> Auszuschließende Verzeichnisse oder Dateinamen
     */
    private array $ignoredNames = [
        '.git',
        '.env', // Enthält Secrets
        '.vscode',
        '.idea',
        '.phpunit.cache',
        '.phpunit.result.cache',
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

        $treeLines = $this->scanDirectory($this->rootDir, '');
        foreach ($treeLines as $treeLine) {
            $lines[] = $treeLine;
        }

        $lines[] = '```';
        $lines[] = '';

        return implode("\n", $lines);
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
        $isStorageSubdir = ($relParent === 'storage' || str_starts_with($relParent, 'storage/'));

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            if (in_array($entry, $this->ignoredNames, true)) {
                continue;
            }

            // In storage nur getrackte Struktur-Verzeichnisse (mit .gitkeep) und .gitkeep auflisten,
            // damit lokal durch Docker/Runtime erzeugte Ordner (z. B. storage/uploads/changes) nicht mit CI divergieren
            if ($isStorageSubdir) {
                $candidatePath = $dir . '/' . $entry;
                if (is_dir($candidatePath)) {
                    if (!$this->directoryContainsGitkeep($candidatePath)) {
                        continue;
                    }
                } elseif ($entry !== '.gitkeep') {
                    continue;
                }
            }

            $items[] = $entry;
        }

        // Natürliche Sortierung (Ordner und Dateien harmonisch alphabetisch)
        natcasesort($items);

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
        $content = $this->generate();
        return file_put_contents($this->targetFile, $content) !== false;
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
