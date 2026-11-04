<?php
declare(strict_types=1);

namespace Tests\Unit;

use RuntimeException;

/**
 * Unit-Test zur Sicherstellung der Dokumentationsintegrität (Documentation-as-Code).
 * Schlägt fehl, sobald neue Services, CLI-Worker, SQL-Migrationen, ENV-Variablen,
 * Admin-Controller oder Fach-Controller hinzugefügt werden, ohne dass
 * docs/TECHNICAL_DOCUMENTATION.md, docs/ADMIN_MANUAL.md bzw. docs/USER_MANUAL.md aktualisiert wurden.
 */
final class DocumentationIntegrityTest
{
    private string $rootDir;
    private string $techDocPath;
    private string $adminDocPath;
    private string $userDocPath;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir      = dirname(__DIR__, 2);
        $this->techDocPath  = $this->rootDir . '/docs/TECHNICAL_DOCUMENTATION.md';
        $this->adminDocPath = $this->rootDir . '/docs/ADMIN_MANUAL.md';
        $this->userDocPath  = $this->rootDir . '/docs/USER_MANUAL.md';
    }

    public function runAll(): void
    {
        $this->testTechnicalDocumentationFileExistsAndIsComprehensive();
        $this->testAllSqlMigrationsAreDocumented();
        $this->testAllCliScriptsAreDocumented();
        $this->testAllDomainServicesAreDocumented();
        $this->testAllEnvironmentVariablesAreDocumented();
        $this->testAdminManualExistsAndCoversAllAdminControllers();
        $this->testUserManualExistsAndCoversAllCoreControllers();
        $this->testRoadmapExistsAndCoversAllFeatureDocuments();
        $this->testPermissionsDocExistsAndCoversAllDefinedPermissions();
        $this->testFolderTreeIsUpToDate();

        echo "[OK] DocumentationIntegrityTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testPermissionsDocExistsAndCoversAllDefinedPermissions(): void
    {
        $permDocPath = $this->rootDir . '/docs/PERMISSIONS.md';
        if (!file_exists($permDocPath)) {
            throw new RuntimeException("docs/PERMISSIONS.md existiert nicht.");
        }
        $this->assertions++;

        $permDoc = (string) file_get_contents($permDocPath);
        if (strlen($permDoc) < 5000) {
            throw new RuntimeException("docs/PERMISSIONS.md ist zu klein (< 5 KB).");
        }
        $this->assertions++;

        $definedPermissions = [];
        $migrations = glob($this->rootDir . '/database/migrations/*.sql');
        if ($migrations !== false) {
            foreach ($migrations as $migFile) {
                $migContent = (string) file_get_contents($migFile);
                if (preg_match_all("/INSERT(?:\s+IGNORE)?\s+INTO\s+`?permissions`?\s*\([^)]+\)\s*VALUES\s*(.*?)(?:ON\s+DUPLICATE|;)/is", $migContent, $blocks)) {
                    foreach ($blocks[1] as $block) {
                        if (preg_match_all("/\(\s*'([^']+)'\s*,\s*'([^']+)'\s*,\s*'([^']+)'\s*\)/s", $block, $rows, PREG_SET_ORDER)) {
                            foreach ($rows as $r) {
                                $definedPermissions[$r[1]] = true;
                            }
                        }
                    }
                }
            }
        }

        $seederFile = $this->rootDir . '/database/seeds/DatabaseSeeder.php';
        if (file_exists($seederFile)) {
            $seederContent = (string) file_get_contents($seederFile);
            if (preg_match_all("/\[\s*'slug'\s*=>\s*'([^']+)'\s*,\s*'module'\s*=>\s*'([^']+)'\s*,\s*'description'\s*=>\s*'([^']+)'\s*\]/", $seederContent, $rows, PREG_SET_ORDER)) {
                foreach ($rows as $r) {
                    $definedPermissions[$r[1]] = true;
                }
            }
        }

        foreach (array_keys($definedPermissions) as $permSlug) {
            if (!str_contains($permDoc, $permSlug)) {
                throw new RuntimeException("Berechtigung '$permSlug' ist nicht in docs/PERMISSIONS.md dokumentiert.");
            }
            $this->assertions++;
        }
    }

    private function testFolderTreeIsUpToDate(): void
    {
        $treePath = $this->rootDir . '/docs/FolderTree.md';
        if (!file_exists($treePath)) {
            throw new RuntimeException("docs/FolderTree.md existiert nicht.");
        }
        $this->assertions++;

        require_once $this->rootDir . '/bin/generate_folder_tree.php';
        $generator = new \FolderTreeGenerator($this->rootDir);
        if (!$generator->isUpToDate()) {
            throw new RuntimeException("docs/FolderTree.md ist veraltet. Bitte 'php bin/generate_folder_tree.php' ausführen.");
        }
        $this->assertions++;
    }

    private function testTechnicalDocumentationFileExistsAndIsComprehensive(): void
    {
        if (!file_exists($this->techDocPath)) {
            throw new RuntimeException("docs/TECHNICAL_DOCUMENTATION.md existiert nicht.");
        }
        $this->assertions++;

        $size = filesize($this->techDocPath);
        if ($size === false || $size < 10000) {
            throw new RuntimeException("docs/TECHNICAL_DOCUMENTATION.md ist zu klein oder unvollständig (< 10 KB).");
        }
        $this->assertions++;
    }

    private function testAllSqlMigrationsAreDocumented(): void
    {
        $doc = (string) file_get_contents($this->techDocPath);
        $migrations = glob($this->rootDir . '/database/migrations/*.sql');

        if ($migrations !== false) {
            foreach ($migrations as $file) {
                $base = basename($file);
                if (!str_contains($doc, $base)) {
                    throw new RuntimeException("Migration '$base' ist nicht in docs/TECHNICAL_DOCUMENTATION.md dokumentiert.");
                }
                $this->assertions++;
            }
        }
    }

    private function testAllCliScriptsAreDocumented(): void
    {
        $doc = (string) file_get_contents($this->techDocPath);
        $cliFiles = glob($this->rootDir . '/cli/*.php');

        if ($cliFiles !== false) {
            foreach ($cliFiles as $file) {
                $base = basename($file);
                if (!str_contains($doc, $base)) {
                    throw new RuntimeException("CLI-Skript '$base' ist nicht in docs/TECHNICAL_DOCUMENTATION.md dokumentiert.");
                }
                $this->assertions++;
            }
        }
    }

    private function testAllDomainServicesAreDocumented(): void
    {
        $doc = (string) file_get_contents($this->techDocPath);
        $services = glob($this->rootDir . '/app/Services/*.php');

        if ($services !== false) {
            foreach ($services as $file) {
                $class = basename($file, '.php');
                if (!str_contains($doc, $class)) {
                    throw new RuntimeException("Domain-Service '$class' ist nicht in docs/TECHNICAL_DOCUMENTATION.md dokumentiert.");
                }
                $this->assertions++;
            }
        }
    }

    private function testAllEnvironmentVariablesAreDocumented(): void
    {
        $doc = (string) file_get_contents($this->techDocPath);
        $envFile = $this->rootDir . '/.env.example';

        if (file_exists($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $line = trim($line);
                if (str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                $key = trim(explode('=', $line, 2)[0]);
                if ($key !== '' && !str_contains($doc, $key)) {
                    throw new RuntimeException("Umgebungsvariable '$key' (.env.example) ist nicht in docs/TECHNICAL_DOCUMENTATION.md dokumentiert.");
                }
                $this->assertions++;
            }
        }
    }

    private function testAdminManualExistsAndCoversAllAdminControllers(): void
    {
        if (!file_exists($this->adminDocPath)) {
            throw new RuntimeException("docs/ADMIN_MANUAL.md existiert nicht.");
        }
        $this->assertions++;

        $size = filesize($this->adminDocPath);
        if ($size === false || $size < 5000) {
            throw new RuntimeException("docs/ADMIN_MANUAL.md ist zu klein (< 5 KB).");
        }
        $this->assertions++;

        $adminDoc = (string) file_get_contents($this->adminDocPath);
        $adminControllers = glob($this->rootDir . '/app/Controllers/Admin/*.php');

        if ($adminControllers !== false) {
            foreach ($adminControllers as $file) {
                $class = basename($file, '.php');
                if (!str_contains($adminDoc, $class)) {
                    throw new RuntimeException("Admin-Controller '$class' ist nicht in docs/ADMIN_MANUAL.md dokumentiert.");
                }
                $this->assertions++;
            }
        }
    }

    private function testUserManualExistsAndCoversAllCoreControllers(): void
    {
        if (!file_exists($this->userDocPath)) {
            throw new RuntimeException("docs/USER_MANUAL.md existiert nicht.");
        }
        $this->assertions++;

        $size = filesize($this->userDocPath);
        if ($size === false || $size < 5000) {
            throw new RuntimeException("docs/USER_MANUAL.md ist zu klein (< 5 KB).");
        }
        $this->assertions++;

        $userDoc = (string) file_get_contents($this->userDocPath);
        $coreControllers = glob($this->rootDir . '/app/Controllers/*.php');

        if ($coreControllers !== false) {
            foreach ($coreControllers as $file) {
                $class = basename($file, '.php');
                if (!str_contains($userDoc, $class)) {
                    throw new RuntimeException("Fach-Controller '$class' ist nicht in docs/USER_MANUAL.md dokumentiert.");
                }
                $this->assertions++;
            }
        }

        // Modulare Rollen-Handbücher in docs/user_manual/ prüfen
        $subManuals = [
            'docs/user_manual/01_requester_guide.md',
            'docs/user_manual/02_agent_guide.md',
            'docs/user_manual/03_approver_guide.md',
            'docs/user_manual/04_itil_specialist_guide.md',
        ];
        $allSubManualsContent = '';
        foreach ($subManuals as $subManual) {
            $subPath = $this->rootDir . '/' . $subManual;
            if (!file_exists($subPath)) {
                throw new RuntimeException("Modulares Benutzer-Handbuch '$subManual' existiert nicht.");
            }
            $this->assertions++;
            $subSize = filesize($subPath);
            if ($subSize === false || $subSize < 2000) {
                throw new RuntimeException("Modulares Benutzer-Handbuch '$subManual' ist zu klein (< 2 KB).");
            }
            $this->assertions++;
            $allSubManualsContent .= "\n" . (string) file_get_contents($subPath);
        }

        // Sicherstellen, dass jeder Fach-Controller auch in den Rollen-Handbüchern abgedeckt ist
        if ($coreControllers !== false) {
            foreach ($coreControllers as $file) {
                $class = basename($file, '.php');
                if (!str_contains($allSubManualsContent, $class)) {
                    throw new RuntimeException("Fach-Controller '$class' ist nicht in den modularen Rollen-Handbüchern (docs/user_manual/) dokumentiert.");
                }
                $this->assertions++;
            }
        }
    }

    private function testRoadmapExistsAndCoversAllFeatureDocuments(): void
    {
        $roadmapPath = $this->rootDir . '/docs/roadmap.md';
        if (!file_exists($roadmapPath)) {
            throw new RuntimeException("docs/roadmap.md existiert nicht.");
        }
        $this->assertions++;

        $roadmap = (string) file_get_contents($roadmapPath);
        $features = glob($this->rootDir . '/docs/features/*.md');

        if ($features !== false) {
            foreach ($features as $file) {
                $base = basename($file);
                if ($base === '_template.md') {
                    continue;
                }
                if (!str_contains($roadmap, $base)) {
                    throw new RuntimeException("Feature-Spezifikation '$base' ist nicht in docs/roadmap.md dokumentiert.");
                }
                $this->assertions++;
            }
        }
    }
}
