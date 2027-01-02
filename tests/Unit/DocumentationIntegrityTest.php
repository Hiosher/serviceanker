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
        $this->testAllViewsComplyWithGuiGuidelines();
        $this->testCoreSecurityInvariants();
        $this->testI18nLanguagePacksIntegrity();
        $this->testProjectVersionAndUnifiedDocumentationHeaders();
        $this->testMkdocsPortalLinksAndAnchorsIntegrity();
        $this->testImportExportSchemaSyncAndCoverage();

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

        $enPermDocPath = $this->rootDir . '/docs/en/PERMISSIONS.md';
        if (!file_exists($enPermDocPath) || (filesize($enPermDocPath) ?: 0) < 5000) {
            throw new RuntimeException("docs/en/PERMISSIONS.md existiert nicht oder ist zu klein (< 5 KB).");
        }
        $this->assertions++;
        $enPermDoc = (string) file_get_contents($enPermDocPath);
        foreach (array_keys($definedPermissions) as $permSlug) {
            if (!str_contains($enPermDoc, $permSlug)) {
                throw new RuntimeException("Berechtigung '$permSlug' ist nicht in docs/en/PERMISSIONS.md dokumentiert.");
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
            $diffLines = $generator->getDiffSummary();
            $diffHint = $diffLines !== [] ? ' (' . implode(' | ', $diffLines) . ')' : '';
            throw new RuntimeException("docs/FolderTree.md ist veraltet. Bitte 'php bin/generate_folder_tree.php' ausführen." . $diffHint);
        }
        $this->assertions++;

        // Lokale .gitignore-Artefakte dürfen niemals in docs/FolderTree.md erscheinen (CI-Drift-Schutz)
        $treeContent = (string) file_get_contents($treePath);
        foreach (['.help_local', '.env.local', 'site_src/', 'maintenance.flag'] as $forbiddenEntry) {
            if (str_contains($treeContent, $forbiddenEntry)) {
                throw new RuntimeException("docs/FolderTree.md enthält ignorierten lokalen Eintrag '{$forbiddenEntry}'.");
            }
            $this->assertions++;
        }

        // Isolierter Test für Fallback-Modus (ohne .git) und Diff-Zusammenfassung
        $tmpDir = sys_get_temp_dir() . '/serviceanker_foldertree_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/docs', 0755, true);
        mkdir($tmpDir . '/storage/logs', 0755, true);
        mkdir($tmpDir . '/storage/uploads/tmp_runtime', 0755, true);
        mkdir($tmpDir . '/site', 0755, true);
        file_put_contents($tmpDir . '/.env.example', "APP_ENV=local\n");
        file_put_contents($tmpDir . '/.env.local', "SECRET=1\n");
        file_put_contents($tmpDir . '/.help_local', "local notes\n");
        file_put_contents($tmpDir . '/maintenance.flag', "1\n");
        file_put_contents($tmpDir . '/notes.swp', "swap\n");
        file_put_contents($tmpDir . '/site/index.html', "<h1>build</h1>\n");
        file_put_contents($tmpDir . '/storage/logs/.gitkeep', "");
        file_put_contents($tmpDir . '/storage/logs/php_error.log', "err\n");
        file_put_contents($tmpDir . '/storage/uploads/tmp_runtime/test.bin', "x\n");
        file_put_contents($tmpDir . '/README.md', "# Test\n");

        try {
            $tmpGenerator = new \FolderTreeGenerator($tmpDir);
            if (!$tmpGenerator->write() || !$tmpGenerator->isUpToDate()) {
                throw new RuntimeException('FolderTreeGenerator::write()/isUpToDate() im Fallback-Modus fehlgeschlagen.');
            }
            $this->assertions++;

            $tmpTree = (string) file_get_contents($tmpDir . '/docs/FolderTree.md');
            foreach (['.env.example', 'README.md', 'storage/', 'logs/', '.gitkeep', 'FolderTree.md'] as $mustContain) {
                if (!str_contains($tmpTree, $mustContain)) {
                    throw new RuntimeException("FolderTreeGenerator-Fallback vermisst erwarteten Eintrag '{$mustContain}'.");
                }
                $this->assertions++;
            }
            foreach (['.env.local', '.help_local', 'maintenance.flag', 'notes.swp', 'site/', 'php_error.log', 'tmp_runtime'] as $mustOmit) {
                if (str_contains($tmpTree, $mustOmit)) {
                    throw new RuntimeException("FolderTreeGenerator-Fallback hat ignorierten Eintrag '{$mustOmit}' nicht ausgeschlossen.");
                }
                $this->assertions++;
            }

            // Simuliere Drift in docs/FolderTree.md und prüfe präzise Diff-Ausgabe
            file_put_contents($tmpDir . '/docs/FolderTree.md', str_replace("├── README.md", "├── .help_local\n├── README.md", $tmpTree));
            if ($tmpGenerator->isUpToDate()) {
                throw new RuntimeException('FolderTreeGenerator::isUpToDate() muss Drift erkennen.');
            }
            $diffs = $tmpGenerator->getDiffSummary();
            if ($diffs === [] || !str_contains($diffs[0], '.help_local')) {
                throw new RuntimeException('FolderTreeGenerator::getDiffSummary() muss die abweichende Zeile benennen.');
            }
            $this->assertions += 2;

            // Optionaler Git-Modus-Test: beliebige projektspezifische .gitignore-Regel wird automatisch respektiert
            if (function_exists('proc_open')) {
                $initProc = @proc_open(['git', 'init', '-q', $tmpDir], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (is_resource($initProc)) {
                    fclose($pipes[0]);
                    stream_get_contents($pipes[1]);
                    fclose($pipes[1]);
                    stream_get_contents($pipes[2]);
                    fclose($pipes[2]);
                    if (proc_close($initProc) === 0) {
                        file_put_contents($tmpDir . '/.gitignore', "custom_local_notes.txt\nignored_dir/\n");
                        file_put_contents($tmpDir . '/custom_local_notes.txt', "ignored via .gitignore\n");
                        mkdir($tmpDir . '/ignored_dir', 0755, true);
                        file_put_contents($tmpDir . '/ignored_dir/secret.txt', "secret\n");
                        file_put_contents($tmpDir . '/new_untracked_source.php', "<?php\n");

                        $gitGen = new \FolderTreeGenerator($tmpDir);
                        $gitTree = $gitGen->generate();
                        if (str_contains($gitTree, 'custom_local_notes.txt') || str_contains($gitTree, 'ignored_dir/')) {
                            throw new RuntimeException('FolderTreeGenerator im Git-Modus hat .gitignore-Einträge nicht ausgeschlossen.');
                        }
                        if (!str_contains($gitTree, 'new_untracked_source.php')) {
                            throw new RuntimeException('FolderTreeGenerator im Git-Modus muss neue nicht-ignorierte Dateien erfassen.');
                        }
                        $this->assertions += 2;
                    }
                }
            }
        } finally {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($tmpDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $entry) {
                $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
            }
            @rmdir($tmpDir);
        }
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
        $services = array_merge(
            glob($this->rootDir . '/app/Services/*.php') ?: [],
            glob($this->rootDir . '/app/Services/*/*.php') ?: [],
            glob($this->rootDir . '/app/Controllers/Api/*.php') ?: [],
            glob($this->rootDir . '/app/Controllers/Irm/*.php') ?: []
        );

        foreach ($services as $file) {
            $class = basename($file, '.php');
            if (!str_contains($doc, $class)) {
                throw new RuntimeException("Domain-Service oder API-/IRM-Controller '$class' ist nicht in docs/TECHNICAL_DOCUMENTATION.md dokumentiert.");
            }
            $this->assertions++;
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
        $adminControllers = array_merge(
            glob($this->rootDir . '/app/Controllers/Admin/*.php') ?: [],
            glob($this->rootDir . '/app/Controllers/Irm/*.php') ?: []
        );

        foreach ($adminControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($adminDoc, $class)) {
                throw new RuntimeException("Admin-/IRM-Controller '$class' ist nicht in docs/ADMIN_MANUAL.md dokumentiert.");
            }
            $this->assertions++;
        }

        // 16 Admin-Modulhandbücher (docs/modules/admin/) prüfen
        require_once $this->rootDir . '/app/Enums/SystemModule.php';
        $expectedModuleBasenames = ['00_base.md'];
        foreach (\App\Enums\SystemModule::cases() as $modCase) {
            $expectedModuleBasenames[] = $modCase->manualBasename();
        }

        $allAdminModManualsContent = '';
        foreach ($expectedModuleBasenames as $modBase) {
            $relModPath = 'docs/modules/admin/' . $modBase;
            $absModPath = $this->rootDir . '/' . $relModPath;
            if (!file_exists($absModPath)) {
                throw new RuntimeException("Admin-Modulhandbuch '$relModPath' existiert nicht.");
            }
            $this->assertions++;
            $modSize = filesize($absModPath);
            if ($modSize === false || $modSize < 1500) {
                throw new RuntimeException("Admin-Modulhandbuch '$relModPath' ist zu klein (< 1.5 KB).");
            }
            $this->assertions++;
            if (!str_contains($adminDoc, 'modules/admin/' . $modBase)) {
                throw new RuntimeException("Admin-Modulhandbuch '$relModPath' ist nicht in docs/ADMIN_MANUAL.md verlinkt.");
            }
            $this->assertions++;
            $allAdminModManualsContent .= "\n" . (string) file_get_contents($absModPath);
        }

        foreach ($adminControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($allAdminModManualsContent, $class)) {
                throw new RuntimeException("Admin-/IRM-Controller '$class' ist nicht in den Admin-Modulhandbüchern (docs/modules/admin/) dokumentiert.");
            }
            $this->assertions++;
        }

        // Keine internen Entwicklungs-IDs (F-0XX, ADR-0XX, features/XXX-...) in Admin-Handbüchern (DE & EN)
        $internalRefPattern = '/\b(?:F-\d{2,3}|ADR-\d{2,3})\b|features\/\d{3}-/';
        if (preg_match($internalRefPattern, $adminDoc, $m)) {
            throw new RuntimeException("docs/ADMIN_MANUAL.md enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
        }
        $this->assertions++;
        foreach ($expectedModuleBasenames as $modBase) {
            $relModPath = 'docs/modules/admin/' . $modBase;
            $modContent = (string) file_get_contents($this->rootDir . '/' . $relModPath);
            if (preg_match($internalRefPattern, $modContent, $m)) {
                throw new RuntimeException("Admin-Modulhandbuch '$relModPath' enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
            }
            $this->assertions++;
        }

        // Englische Admin-Handbücher (docs/en/ADMIN_MANUAL.md & docs/en/modules/admin/*.md) prüfen (F-075)
        $enAdminDocPath = $this->rootDir . '/docs/en/ADMIN_MANUAL.md';
        if (!file_exists($enAdminDocPath) || (filesize($enAdminDocPath) ?: 0) < 5000) {
            throw new RuntimeException("docs/en/ADMIN_MANUAL.md existiert nicht oder ist zu klein (< 5 KB).");
        }
        $this->assertions++;
        $enAdminDoc = (string) file_get_contents($enAdminDocPath);
        if (preg_match($internalRefPattern, $enAdminDoc, $m)) {
            throw new RuntimeException("docs/en/ADMIN_MANUAL.md enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
        }
        $this->assertions++;
        foreach ($adminControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($enAdminDoc, $class)) {
                throw new RuntimeException("Admin-/IRM-Controller '$class' ist nicht in docs/en/ADMIN_MANUAL.md dokumentiert.");
            }
            $this->assertions++;
        }
        $allEnAdminModContent = '';
        foreach ($expectedModuleBasenames as $modBase) {
            $relEnModPath = 'docs/en/modules/admin/' . $modBase;
            $absEnModPath = $this->rootDir . '/' . $relEnModPath;
            if (!file_exists($absEnModPath) || (filesize($absEnModPath) ?: 0) < 1500) {
                throw new RuntimeException("Englisches Admin-Modulhandbuch '$relEnModPath' fehlt oder ist zu klein (< 1.5 KB).");
            }
            $this->assertions++;
            if (!str_contains($enAdminDoc, 'modules/admin/' . $modBase)) {
                throw new RuntimeException("Englisches Admin-Modulhandbuch '$relEnModPath' ist nicht in docs/en/ADMIN_MANUAL.md verlinkt.");
            }
            $this->assertions++;
            $enModContent = (string) file_get_contents($absEnModPath);
            if (preg_match($internalRefPattern, $enModContent, $m)) {
                throw new RuntimeException("Englisches Admin-Modulhandbuch '$relEnModPath' enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
            }
            $this->assertions++;
            $allEnAdminModContent .= "\n" . $enModContent;
        }
        foreach ($adminControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($allEnAdminModContent, $class)) {
                throw new RuntimeException("Admin-/IRM-Controller '$class' ist nicht in docs/en/modules/admin/ dokumentiert.");
            }
            $this->assertions++;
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
        $coreControllers = array_merge(
            glob($this->rootDir . '/app/Controllers/*.php') ?: [],
            glob($this->rootDir . '/app/Controllers/Irm/*.php') ?: []
        );

        foreach ($coreControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($userDoc, $class)) {
                throw new RuntimeException("Fach-/IRM-Controller '$class' ist nicht in docs/USER_MANUAL.md dokumentiert.");
            }
            $this->assertions++;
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

        // 16 Benutzer-Modulhandbücher (docs/modules/user/) prüfen
        require_once $this->rootDir . '/app/Enums/SystemModule.php';
        $expectedModuleBasenames = ['00_base.md'];
        foreach (\App\Enums\SystemModule::cases() as $modCase) {
            $expectedModuleBasenames[] = $modCase->manualBasename();
        }

        $allUserModManualsContent = '';
        foreach ($expectedModuleBasenames as $modBase) {
            $relModPath = 'docs/modules/user/' . $modBase;
            $absModPath = $this->rootDir . '/' . $relModPath;
            if (!file_exists($absModPath)) {
                throw new RuntimeException("Benutzer-Modulhandbuch '$relModPath' existiert nicht.");
            }
            $this->assertions++;
            $modSize = filesize($absModPath);
            if ($modSize === false || $modSize < 1500) {
                throw new RuntimeException("Benutzer-Modulhandbuch '$relModPath' ist zu klein (< 1.5 KB).");
            }
            $this->assertions++;
            if (!str_contains($userDoc, 'modules/user/' . $modBase)) {
                throw new RuntimeException("Benutzer-Modulhandbuch '$relModPath' ist nicht in docs/USER_MANUAL.md verlinkt.");
            }
            $this->assertions++;
            $allUserModManualsContent .= "\n" . (string) file_get_contents($absModPath);
        }

        foreach ($coreControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($allUserModManualsContent, $class)) {
                throw new RuntimeException("Fach-/IRM-Controller '$class' ist nicht in den Benutzer-Modulhandbüchern (docs/modules/user/) dokumentiert.");
            }
            $this->assertions++;
        }

        // Keine internen Entwicklungs-IDs (F-0XX, ADR-0XX, features/XXX-...) in Benutzer-Handbüchern (DE & EN)
        $internalRefPattern = '/\b(?:F-\d{2,3}|ADR-\d{2,3})\b|features\/\d{3}-/';
        if (preg_match($internalRefPattern, $userDoc, $m)) {
            throw new RuntimeException("docs/USER_MANUAL.md enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
        }
        $this->assertions++;
        foreach ($subManuals as $subManual) {
            $subContent = (string) file_get_contents($this->rootDir . '/' . $subManual);
            if (preg_match($internalRefPattern, $subContent, $m)) {
                throw new RuntimeException("Rollen-Handbuch '$subManual' enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
            }
            $this->assertions++;
        }
        foreach ($expectedModuleBasenames as $modBase) {
            $relModPath = 'docs/modules/user/' . $modBase;
            $modContent = (string) file_get_contents($this->rootDir . '/' . $relModPath);
            if (preg_match($internalRefPattern, $modContent, $m)) {
                throw new RuntimeException("Benutzer-Modulhandbuch '$relModPath' enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
            }
            $this->assertions++;
        }

        // Englische Benutzer-Handbücher (docs/en/USER_MANUAL.md, 4 Rollen-Guides, 16 Modulhandbücher) prüfen (F-075)
        $enUserDocPath = $this->rootDir . '/docs/en/USER_MANUAL.md';
        if (!file_exists($enUserDocPath) || (filesize($enUserDocPath) ?: 0) < 5000) {
            throw new RuntimeException("docs/en/USER_MANUAL.md existiert nicht oder ist zu klein (< 5 KB).");
        }
        $this->assertions++;
        $enUserDoc = (string) file_get_contents($enUserDocPath);
        if (preg_match($internalRefPattern, $enUserDoc, $m)) {
            throw new RuntimeException("docs/en/USER_MANUAL.md enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
        }
        $this->assertions++;
        foreach ($coreControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($enUserDoc, $class)) {
                throw new RuntimeException("Fach-/IRM-Controller '$class' ist nicht in docs/en/USER_MANUAL.md dokumentiert.");
            }
            $this->assertions++;
        }
        $allEnSubContent = '';
        foreach ($subManuals as $subManual) {
            $enSubRel = 'docs/en/' . substr($subManual, strlen('docs/'));
            $enSubAbs = $this->rootDir . '/' . $enSubRel;
            if (!file_exists($enSubAbs) || (filesize($enSubAbs) ?: 0) < 2000) {
                throw new RuntimeException("Englisches Rollen-Handbuch '$enSubRel' fehlt oder ist zu klein (< 2 KB).");
            }
            $this->assertions++;
            $enSubContent = (string) file_get_contents($enSubAbs);
            if (preg_match($internalRefPattern, $enSubContent, $m)) {
                throw new RuntimeException("Englisches Rollen-Handbuch '$enSubRel' enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
            }
            $this->assertions++;
            $allEnSubContent .= "\n" . $enSubContent;
        }
        foreach ($coreControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($allEnSubContent, $class)) {
                throw new RuntimeException("Fach-/IRM-Controller '$class' ist nicht in docs/en/user_manual/ dokumentiert.");
            }
            $this->assertions++;
        }
        $allEnUserModContent = '';
        foreach ($expectedModuleBasenames as $modBase) {
            $relEnModPath = 'docs/en/modules/user/' . $modBase;
            $absEnModPath = $this->rootDir . '/' . $relEnModPath;
            if (!file_exists($absEnModPath) || (filesize($absEnModPath) ?: 0) < 1500) {
                throw new RuntimeException("Englisches Benutzer-Modulhandbuch '$relEnModPath' fehlt oder ist zu klein (< 1.5 KB).");
            }
            $this->assertions++;
            if (!str_contains($enUserDoc, 'modules/user/' . $modBase)) {
                throw new RuntimeException("Englisches Benutzer-Modulhandbuch '$relEnModPath' ist nicht in docs/en/USER_MANUAL.md verlinkt.");
            }
            $this->assertions++;
            $enModContent = (string) file_get_contents($absEnModPath);
            if (preg_match($internalRefPattern, $enModContent, $m)) {
                throw new RuntimeException("Englisches Benutzer-Modulhandbuch '$relEnModPath' enthält interne Entwicklungs-Referenz '{$m[0]}' (für Leser unzulässig).");
            }
            $this->assertions++;
            $allEnUserModContent .= "\n" . $enModContent;
        }
        foreach ($coreControllers as $file) {
            $class = basename($file, '.php');
            if (!str_contains($allEnUserModContent, $class)) {
                throw new RuntimeException("Fach-/IRM-Controller '$class' ist nicht in docs/en/modules/user/ dokumentiert.");
            }
            $this->assertions++;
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

    private function testAllViewsComplyWithGuiGuidelines(): void
    {
        $iconHelperContent = (string) file_get_contents($this->rootDir . '/app/Core/IconHelper.php');
        preg_match_all("/'([a-z0-9-]+)'\s*=>\s*\[/", $iconHelperContent, $iconMatches);
        $registeredIcons = array_flip($iconMatches[1] ?? []);

        $standaloneH1Allowed = array_flip([
            'views/layouts/app.php',
            'views/layouts/guest.php',
            'views/auth/login.php',
            'views/auth/forgot_password.php',
            'views/auth/mfa.php',
            'views/auth/reset_invalid.php',
            'views/auth/reset_password.php',
            'views/errors/403.php',
            'views/errors/404.php',
            'views/errors/500.php',
            'views/errors/503.php',
            'views/errors/module_disabled.php',
            'views/feedback/invalid.php',
            'views/feedback/show.php',
            'views/feedback/success.php',
            'views/maintenance.php',
        ]);

        // Legacy-Ratchets (Zero-New-Violations, DOC-07, GUI-07)
        $legacyInlineStyleCaps = [
            'views/cmdb/topology.php' => 2,
            'views/contracts/show.php' => 1,
            'views/layouts/app.php' => 3,
            'views/licenses/index.php' => 1,
            'views/licenses/show.php' => 2,
            'views/major_incidents/index.php' => 39,
            'views/major_incidents/pir.php' => 36,
            'views/major_incidents/war_room.php' => 68,
            'views/problems/create.php' => 16,
            'views/problems/index.php' => 20,
            'views/problems/show.php' => 109,
            'views/procurement/_test_matrix.php' => 12,
            'views/procurement/create.php' => 9,
            'views/procurement/edit.php' => 12,
            'views/procurement/index.php' => 1,
            'views/procurement/show.php' => 55,
            'views/tickets/create_request.php' => 3,
            'views/tickets/show.php' => 266,
        ];

        // Explizite Ausnahmenliste für den 2-Stufen-Tabellenstandard (§ 5.4, F-129)
        $tableStandardAllowlist = array_flip([
            'views/changes/calendar.php',
            'views/admin/transitions/index.php',
            'views/procurement/_test_matrix.php',
            'views/data/template_form.php',
            'views/data/import_wizard.php',
            'views/admin/procurement_blueprints/form.php',
            'views/profile/index.php',
            'views/admin/user_edit.php',
            'views/dashboard/index.php',
        ]);
        $tableStructuralDeltas = [
            'views/admin/mail/index.php' => 1,
            'views/cmdb/baseline_diff.php' => 1,
        ];

        // Verbindliches ServiceAnker-Utility-System (GUI-08):
        // (1) Hartes Verbot von Bootstrap-Utility- & Alt-Klassen in CSS, Views und JS
        // (2) Harte Existenzprüfung aller genutzten ServiceAnker-Utility-Namensräume gegen main.css & components.css
        $bootstrapUtilityCore = 'd-(?:none|flex|inline-flex|block|inline|inline-block|grid)'
            . '|flex-wrap|align-items-[a-z-]+|justify-content-[a-z-]+|gap-[0-5]|(?:m|p)[trblxyse]?-[0-5]'
            . '|fw-[a-z-]+|font-weight-bold|fs-[1-6]|small|h[1-6]|row'
            . '|col(?:-(?:auto|[0-9]+|(?:xs|sm|md|lg|xl|xxl)(?:-(?:auto|[0-9]+))?))?'
            . '|badge-secondary|btn-(?:warning|info|success)';
        $bootstrapTokenPattern = '/(?<![a-zA-Z0-9_-])(' . $bootstrapUtilityCore . ')(?![a-zA-Z0-9_-])/';
        $bootstrapCssSelectorPattern = '/\.(' . $bootstrapUtilityCore . ')(?![a-zA-Z0-9_-])/';
        $utilityNamespacePattern = '/(?<![a-zA-Z0-9_-])((?:m|p)[trblxyse]?-[a-z0-9-]+|gap-[a-z0-9-]+|flex-[a-z0-9-]+|items-[a-z0-9-]+|is-[a-z0-9-]+|text-[a-z0-9-]+|inline-cluster|form-hint)(?![a-zA-Z0-9_-])/';

        $cssFiles = glob($this->rootDir . '/public/assets/css/*.css') ?: [];
        sort($cssFiles);
        $definedCssClasses = [];
        $definedCssVars = [];
        $cleanCssByFile = [];
        foreach ($cssFiles as $cssPath) {
            $relCss = str_replace('\\', '/', substr($cssPath, strlen($this->rootDir) + 1));
            $cleanCss = (string) preg_replace('/\/\*.*?\*\//s', '', (string) file_get_contents($cssPath));
            $cleanCss = (string) preg_replace('/url\([^)]*\)|"[^"]*"|\'[^\']*\'/', '', $cleanCss);
            $cleanCssByFile[$relCss] = $cleanCss;
            if (preg_match($bootstrapCssSelectorPattern, $cleanCss, $mCssBs)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.3, GUI-08) in '$relCss': Verbotener Bootstrap-Utility-/Alt-Selektor '.{$mCssBs[1]}'.");
            }
            if (preg_match_all('/\.([a-zA-Z_-][a-zA-Z0-9_-]*)/', $cleanCss, $mCssDef)) {
                foreach ($mCssDef[1] as $definedClass) {
                    $definedCssClasses[$definedClass] = true;
                }
            }
            if (preg_match_all('/(--[a-zA-Z0-9_-]+)\s*:/', $cleanCss, $mVarDef)) {
                foreach ($mVarDef[1] as $definedVar) {
                    $definedCssVars[$definedVar] = true;
                }
            }
            $this->assertions++;
        }
        foreach ($cleanCssByFile as $relCss => $cleanCss) {
            if (preg_match_all('/var\(\s*(--[a-zA-Z0-9_-]+)\s*\)/', $cleanCss, $mVarUse)) {
                foreach (array_unique($mVarUse[1]) as $usedVar) {
                    if (!isset($definedCssVars[$usedVar])) {
                        throw new RuntimeException("GUI-Richtlinienverstoß (§ 2.1, GUI-02) in '$relCss': Undefinierte CSS-Variable '$usedVar' ohne Fallback.");
                    }
                }
            }
            $this->assertions++;
        }

        $viewIter = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->rootDir . '/views', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($viewIter as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo || $fileInfo->getExtension() !== 'php') {
                continue;
            }
            $viewPath = $fileInfo->getPathname();
            $relView = str_replace('\\', '/', substr($viewPath, strlen($this->rootDir) + 1));
            $viewContent = (string) file_get_contents($viewPath);

            if (preg_match_all('/<script\b[^>]*>/i', $viewContent, $scriptMatches)) {
                foreach ($scriptMatches[0] as $tag) {
                    if (($relView === 'views/layouts/app.php' || $relView === 'views/layouts/guest.php') && stripos($tag, 'src=') !== false) {
                        continue;
                    }
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 7.3) in '$relView': Unerlaubtes <script>-Tag.");
                }
            }
            if (stripos($viewContent, '<style') !== false) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 2) in '$relView': Unerlaubtes <style>-Tag.");
            }
            if (!isset($standaloneH1Allowed[$relView]) && stripos($viewContent, '<h1') !== false) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 3.2) in '$relView': Doppeltes <h1>-Tag.");
            }
            if (preg_match('/[\s\/]on[a-z]{2,}\s*=/i', $viewContent, $mEv)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 7.3) in '$relView': Inline-Event-Handler '" . trim($mEv[0]) . "'.");
            }
            if ($relView !== 'views/layouts/app.php') {
                if (preg_match_all('/(?<!&)#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\b/', $viewContent, $hexMatches, PREG_OFFSET_CAPTURE)) {
                    foreach ($hexMatches[0] as [$hexVal, $offset]) {
                        $prefix = substr($viewContent, max(0, $offset - 8), 8);
                        if (stripos($prefix, 'href=') === false && stripos($prefix, 'target=') === false) {
                            throw new RuntimeException("GUI-Richtlinienverstoß (§ 2.1) in '$relView': Direkter Hex-Farbwert '$hexVal'.");
                        }
                    }
                }
            }
            if (preg_match('/\be\s*\(\s*safe_href\s*\(/', $viewContent)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 7.2, GUI-01) in '$relView': Doppeltes Escaping e(safe_href(...)).");
            }
            if (preg_match('/\bproc-toolbar(?:-actions)?\b/', $viewContent, $mProcTb)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.6, GUI-05) in '$relView': Verbotene Toolbar-Klasse '{$mProcTb[0]}'.");
            }
            $viewHead = implode("\n", array_slice(explode("\n", $viewContent), 0, 5));
            if (!str_contains($viewHead, 'declare(strict_types=1);')) {
                throw new RuntimeException("Architekturverstoß (ADR § 1, ARCH-12) in '$relView': Fehlende declare(strict_types=1);-Deklaration.");
            }
            if (preg_match('/\$_(?:GET|POST|SERVER|COOKIE|SESSION|REQUEST)\b/', $viewContent, $mSuper)) {
                throw new RuntimeException("Architekturverstoß (ADR § 1, ARCH-15) in '$relView': Direkter Superglobal-Zugriff '{$mSuper[0]}' in View.");
            }
            $inlineStyleCount = preg_match_all('/\bstyle\s*=\s*["\']/', $viewContent);
            $inlineStyleCap = $legacyInlineStyleCaps[$relView] ?? 0;
            if ($inlineStyleCount > $inlineStyleCap) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 7.3, DOC-07) in '$relView': Neue Inline-style=\"...\"-Attribute ({$inlineStyleCount} > {$inlineStyleCap}).");
            }
            if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2190}-\x{21FF}]/u', $viewContent)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.7) in '$relView': Emoji oder Unicode-Pfeil/Symbol.");
            }
            if (preg_match('/&(?:r|l|u|d)arr;/', $viewContent, $mArr)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.7, GUI-09) in '$relView': HTML-Pfeil-Entität '{$mArr[0]}' statt svg_icon().");
            }
            if (preg_match_all("/svg_icon\(\s*'([^']+)'/", $viewContent, $iconCalls)) {
                foreach ($iconCalls[1] as $iconName) {
                    if (!isset($registeredIcons[$iconName])) {
                        throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.7) in '$relView': Unbekanntes svg_icon('$iconName').");
                    }
                }
            }
            if (preg_match('/class=["\']badge["\']|\bbadge-secondary\b|\bbtn-(?:warning|info|success)\b/', $viewContent, $mBadge)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.3/5.5) in '$relView': Undefinierte Klasse '{$mBadge[0]}'.");
            }
            if (preg_match('/\b(adm-cr-header|adm-macro-header|adm-int-toolbar|adm-scim-toolbar|adm-ldap-toolbar|adm-usr-toolbar|adm-rbac-toolbar|adm-sso-toolbar|adm-mail-page-header|adm-mail-hub-header|adm-cr-filter-bar|adm-cat-filter-bar|adm-mail-filter-form|adm-macro-filter-form|data-filter-bar|irm-page-toolbar|content-header)\b/', $viewContent, $mLayout)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.6/5.3.1, F-069) in '$relView': Veraltete Toolbar-/Filter-Klasse '{$mLayout[1]}'.");
            }
            if (preg_match('/\bdata-auto-submit\s*=/', $viewContent)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.3.1, F-069) in '$relView': Veraltetes Attribut 'data-auto-submit' statt 'data-submit-on-change=\"true\"'.");
            }
            if (preg_match('/\b(?:alert|confirm|prompt)\s*\(/', $viewContent, $mDlg)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.9) in '$relView': Nativer Browser-Dialog '{$mDlg[0]}'.");
            }
            if ($relView !== 'views/partials/flash_messages.php') {
                if (preg_match('/class=["\'][^"\']*\b(?:flash-stack|sa-toast-container|sa-toast)\b/', $viewContent, $mToast)) {
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.9.2, F-111) in '$relView': Eigener Flash-/Toast-Container '{$mToast[0]}' außerhalb von views/partials/flash_messages.php.");
                }
                if (preg_match("/Session::getFlash\(\s*['\"](?:success|error|danger|warning|info)['\"]/", $viewContent)) {
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.9.2, F-111) in '$relView': Manuelles Session::getFlash() für Standard-Meldungen.");
                }
            }
            if (preg_match('/Session::setFlash\s*\(/', $viewContent)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.9.2, F-111) in '$relView': Ungültiger Aufruf Session::setFlash().");
            }
            if (preg_match('/\b(Ihnen|Ihre|Ihrer|Ihren|Ihrem)\b/u', $viewContent, $mSie)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 6) in '$relView': Formelle Anrede '{$mSie[1]}'.");
            }
            foreach (explode("\n", $viewContent) as $lineText) {
                $trimmedLine = ltrim($lineText);
                if (str_starts_with($trimmedLine, '//') || str_starts_with($trimmedLine, '*') || str_starts_with($trimmedLine, '/*')) {
                    continue;
                }
                if (preg_match('/(Repository|Service::|TicketStateMachine::|new\s+[A-Za-z0-9_\\\\]*Service)/', $trimmedLine, $mSvc)) {
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 7.1) in '$relView': Direkter Service-/Repository-Aufruf '{$mSvc[1]}'.");
                }
            }

            $viewClassChunks = [];
            foreach ([
                '/\sclass\s*=\s*"((?:[^"\\\\]|\\\\.|<\?.*?\?>)*)"/s',
                "/\sclass\s*=\s*'((?:[^'\\\\]|\\\\.|<\?.*?\?>)*)'/s",
            ] as $classAttrRegex) {
                if (preg_match_all($classAttrRegex, $viewContent, $mClassAttr)) {
                    foreach ($mClassAttr[1] as $rawClassAttr) {
                        $viewClassChunks[] = (string) preg_replace('/<\?.*?\?>/s', ' ', $rawClassAttr);
                        if (preg_match_all('/<\?.*?\?>/s', $rawClassAttr, $mPhpInClass)) {
                            foreach ($mPhpInClass[0] as $phpExpr) {
                                if (preg_match_all('/(?:[\?:]|=>|\?\?|\becho\b|\breturn\b|<\?=)\s*[\'"]([a-zA-Z0-9_ -]+)[\'"]/', $phpExpr, $mPhpLit)) {
                                    foreach ($mPhpLit[1] as $litVal) {
                                        $viewClassChunks[] = $litVal;
                                    }
                                }
                            }
                        }
                    }
                }
            }
            foreach ($viewClassChunks as $classChunk) {
                if (preg_match($bootstrapTokenPattern, $classChunk, $mViewBs)) {
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.3, GUI-08) in '$relView': Verbotene Bootstrap-Utility-Klasse '{$mViewBs[1]}'.");
                }
                if (preg_match_all($utilityNamespacePattern, $classChunk, $mViewUtil)) {
                    foreach ($mViewUtil[1] as $utilTok) {
                        if (!isset($definedCssClasses[$utilTok])) {
                            throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.3, GUI-08) in '$relView': Undefinierte Utility-Klasse '$utilTok' (nicht in main.css/components.css definiert).");
                        }
                    }
                }
            }

            $tableTagCount = preg_match_all('/<table\b/i', $viewContent);
            if ($tableTagCount > 0 && !isset($tableStandardAllowlist[$relView])) {
                $pagIncludeCount = preg_match_all('/partials\/pagination\.php/', $viewContent);
                $footerIncludeCount = preg_match_all('/partials\/table_footer\.php/', $viewContent);
                $totalBars = $pagIncludeCount + $footerIncludeCount;
                $hasTableContainer = str_contains($viewContent, 'data-table-fullscreen-card="true"')
                    || str_contains($viewContent, 'table_viewport_attrs(');
                $structuralDelta = $tableStructuralDeltas[$relView] ?? 0;

                if ($totalBars === 0) {
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.4, F-129) in '$relView': Datentabelle ohne pagination.php oder table_footer.php.");
                }
                if (($totalBars + $structuralDelta) < $tableTagCount) {
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.4, F-129) in '$relView': Unvollständige Tabellenabdeckung ({$tableTagCount} <table>, {$totalBars} Partials).");
                }
                if (!$hasTableContainer) {
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.4, F-129) in '$relView': Fehlender Vollbild-/Viewport-Container-Marker.");
                }
                if ($footerIncludeCount > 0) {
                    if (
                        preg_match_all('/\$tableFooterTotal\s*=/', $viewContent) < $footerIncludeCount
                        || preg_match_all('/\$tableFooterKey\s*=/', $viewContent) < $footerIncludeCount
                    ) {
                        throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.4, F-129) in '$relView': Unvollständige table_footer.php-Variablen.");
                    }
                }
                if (preg_match_all('/data-fs-key="([^"]+)"/', $viewContent, $mFsKeys)) {
                    $seenFsKeys = [];
                    foreach ($mFsKeys[1] as $fsKeyVal) {
                        if (str_contains($fsKeyVal, '<?')) {
                            continue;
                        }
                        if (isset($seenFsKeys[$fsKeyVal])) {
                            throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.4, F-121/F-129) in '$relView': Doppelter statischer data-fs-key='{$fsKeyVal}'.");
                        }
                        $seenFsKeys[$fsKeyVal] = true;
                    }
                }
            }
            $this->assertions++;
        }

        // Einheitliches Toast-System, Du-Tonalität & Superglobal-Verbot über App & JS-Module verifizieren (F-111, GUI-04, ARCH-15)
        $appIter = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->rootDir . '/app', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($appIter as $appFile) {
            if (!$appFile instanceof \SplFileInfo || $appFile->getExtension() !== 'php') {
                continue;
            }
            $relApp = str_replace('\\', '/', substr($appFile->getPathname(), strlen($this->rootDir) + 1));
            $appContent = (string) file_get_contents($appFile->getPathname());
            if (preg_match('/Session::setFlash\s*\(/', $appContent)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.9.2, F-111) in '$relApp': Ungültiger Aufruf Session::setFlash().");
            }
            if ($relApp !== 'app/Core/Session.php' && preg_match("/Session::getFlash\(\s*['\"](?:success|error|danger|warning|info)['\"]/", $appContent)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.9.2, F-111) in '$relApp': Manuelles Session::getFlash() für Standard-Meldungen.");
            }
            if (str_starts_with($relApp, 'app/Services/')) {
                if (preg_match('/\$_(?:GET|POST|SERVER|COOKIE|SESSION|REQUEST)\b/', $appContent, $mSvcSuper)) {
                    throw new RuntimeException("Architekturverstoß (ADR § 1, ARCH-15) in '$relApp': Direkter Superglobal-Zugriff '{$mSvcSuper[0]}' in Service.");
                }
                foreach (explode("\n", $appContent) as $svcLine) {
                    $trimmedSvc = ltrim($svcLine);
                    if (str_starts_with($trimmedSvc, '//') || str_starts_with($trimmedSvc, '*') || str_starts_with($trimmedSvc, '/*')) {
                        continue;
                    }
                    if (preg_match('/[\'\"][^\'\"]*\b(Sie|Ihnen|Ihre|Ihrer|Ihren|Ihrem|Ihr)\b[^\'\"]*[\'\"]/u', $svcLine, $mSvcSie)) {
                        throw new RuntimeException("GUI-Richtlinienverstoß (§ 6, GUI-04) in '$relApp': Formelle Anrede '{$mSvcSie[1]}' in Service-String.");
                    }
                }
            }
            $this->assertions++;
        }

        $jsIter = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->rootDir . '/public/assets/js', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($jsIter as $jsFile) {
            if (!$jsFile instanceof \SplFileInfo || $jsFile->getExtension() !== 'js') {
                continue;
            }
            $relJs = str_replace('\\', '/', substr($jsFile->getPathname(), strlen($this->rootDir) + 1));
            $jsContent = (string) file_get_contents($jsFile->getPathname());
            if ($relJs !== 'public/assets/js/modules/modal.js' && preg_match('/\bsa-toast-container\b|className\s*=\s*[\'"`][^\'"`]*\bsa-toast\b/', $jsContent)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.9.2, F-111) in '$relJs': Manuelle .sa-toast-DOM-Erzeugung außerhalb von modal.js.");
            }
            $jsLines = explode("\n", $jsContent);
            foreach ($jsLines as $jsLineIdx => $jsLineText) {
                $trimmedJsLine = ltrim($jsLineText);
                if (str_starts_with($trimmedJsLine, '//') || str_starts_with($trimmedJsLine, '*') || str_starts_with($trimmedJsLine, '/*')) {
                    continue;
                }
                if (preg_match('/\b(?:window\.)?location\.reload\s*\(/', $trimmedJsLine)) {
                    $contextWindow = implode("\n", array_slice($jsLines, max(0, $jsLineIdx - 6), min(7, $jsLineIdx + 1)));
                    if (!str_contains($contextWindow, 'preserveScroll') && !str_contains($contextWindow, 'data-scroll-reset')) {
                        $lineNo = $jsLineIdx + 1;
                        throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.9.3, F-111/F-130) in '$relJs:$lineNo': location.reload() ohne vorheriges preserveScroll().");
                    }
                }
            }
            if (preg_match('/&(?:r|l|u|d)arr;/', $jsContent, $mJsArr)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 5.7, GUI-09) in '$relJs': HTML-Pfeil-Entität '{$mJsArr[0]}' statt SVG-Icon.");
            }
            if (preg_match_all('/(?:querySelector(?:All)?|closest|matches)\s*\(\s*[\'"`]([^\'"`]+)[\'"`]/', $jsContent, $mJsSel)) {
                foreach ($mJsSel[1] as $selStr) {
                    if (preg_match($bootstrapCssSelectorPattern, $selStr, $mJsSelBs)) {
                        throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.3, GUI-08) in '$relJs': Verbotener Bootstrap-Utility-Selektor '.{$mJsSelBs[1]}' in DOM-Abfrage.");
                    }
                }
            }
            if (preg_match('/(?<=[\'"`\s,>+~])\.(' . $bootstrapUtilityCore . ')(?![a-zA-Z0-9_-])/', $jsContent, $mJsDotBs)) {
                throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.3, GUI-08) in '$relJs': Verbotener Bootstrap-Utility-Selektor '.{$mJsDotBs[1]}'.");
            }
            $jsClassChunks = [];
            if (preg_match_all('/\bclass\s*=\s*"([^"]+)"/', $jsContent, $mJsClassDq)) {
                foreach ($mJsClassDq[1] as $rawJsAttr) {
                    $jsClassChunks[] = (string) preg_replace('/\$\{[^}]+\}/', ' ', $rawJsAttr);
                    if (preg_match_all('/\$\{([^}]+)\}/', $rawJsAttr, $mJsInterp)) {
                        foreach ($mJsInterp[1] as $interpExpr) {
                            if (preg_match_all('/(?:[\?:]|\?\?|\|\|)\s*[\'"]([a-zA-Z0-9_ -]+)[\'"]/', $interpExpr, $mJsLit)) {
                                foreach ($mJsLit[1] as $litVal) {
                                    $jsClassChunks[] = $litVal;
                                }
                            }
                        }
                    }
                }
            }
            if (preg_match_all("/\bclass\s*=\s*'([^']+)'/", $jsContent, $mJsClassSq)) {
                foreach ($mJsClassSq[1] as $rawJsAttr) {
                    $jsClassChunks[] = $rawJsAttr;
                }
            }
            if (preg_match_all('/classList\.(?:add|remove|toggle|contains)\s*\(([^)]+)\)/', $jsContent, $mJsCl)) {
                foreach ($mJsCl[1] as $clArgs) {
                    if (preg_match_all('/[\'"]([a-zA-Z0-9_ -]+)[\'"]/', $clArgs, $mJsClArg)) {
                        foreach ($mJsClArg[1] as $litVal) {
                            $jsClassChunks[] = $litVal;
                        }
                    }
                }
            }
            if (preg_match_all('/\.className\s*\+?=\s*[\'"`]([^\'"`]+)[\'"`]/', $jsContent, $mJsCn)) {
                foreach ($mJsCn[1] as $rawJsCn) {
                    $jsClassChunks[] = (string) preg_replace('/\$\{[^}]+\}/', ' ', $rawJsCn);
                    if (preg_match_all('/\$\{([^}]+)\}/', $rawJsCn, $mJsInterp)) {
                        foreach ($mJsInterp[1] as $interpExpr) {
                            if (preg_match_all('/(?:[\?:]|\?\?|\|\|)\s*[\'"]([a-zA-Z0-9_ -]+)[\'"]/', $interpExpr, $mJsLit)) {
                                foreach ($mJsLit[1] as $litVal) {
                                    $jsClassChunks[] = $litVal;
                                }
                            }
                        }
                    }
                }
            }
            foreach ($jsClassChunks as $jsChunk) {
                if (preg_match($bootstrapTokenPattern, $jsChunk, $mJsBs)) {
                    throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.3, GUI-08) in '$relJs': Verbotene Bootstrap-Utility-Klasse '{$mJsBs[1]}'.");
                }
                if (preg_match_all($utilityNamespacePattern, $jsChunk, $mJsUtil)) {
                    foreach ($mJsUtil[1] as $utilTok) {
                        if (!isset($definedCssClasses[$utilTok])) {
                            throw new RuntimeException("GUI-Richtlinienverstoß (§ 4.3, GUI-08) in '$relJs': Undefinierte Utility-Klasse '$utilTok' (nicht in main.css/components.css definiert).");
                        }
                    }
                }
            }
            $this->assertions++;
        }

        $appEntry = (string) file_get_contents($this->rootDir . '/public/assets/js/app.js');
        $posInitScroll = strpos($appEntry, 'initScrollPreservation();');
        $posEarlySidebar = strpos($appEntry, 'restoreSidebarStateEarly();');
        $posAwaitI18n = strpos($appEntry, 'await initI18n();');
        if ($posInitScroll === false || $posAwaitI18n === false || $posInitScroll > $posAwaitI18n) {
            throw new RuntimeException('GUI-Richtlinienverstoß (§ 5.9.3, F-111/F-130) in public/assets/js/app.js: initScrollPreservation() muss synchron vor await initI18n() laufen.');
        }
        if ($posEarlySidebar === false || $posAwaitI18n === false || $posEarlySidebar > $posAwaitI18n) {
            throw new RuntimeException('GUI-Richtlinienverstoß (§ 5.9.3, F-130) in public/assets/js/app.js: restoreSidebarStateEarly() muss synchron vor await initI18n() laufen.');
        }
        $this->assertions += 2;
    }

    private function testCoreSecurityInvariants(): void
    {
        foreach (['cli', 'bin'] as $cliSubdir) {
            $cliFiles = glob($this->rootDir . '/' . $cliSubdir . '/*.php') ?: [];
            foreach ($cliFiles as $cliPath) {
                $relCli = str_replace('\\', '/', substr($cliPath, strlen($this->rootDir) + 1));
                $cliContent = (string) file_get_contents($cliPath);
                $delegatesToGuarded = (bool) preg_match(
                    "/require(?:_once)?\s+[^;]*(?:bootstrap_cli\.php|database\/seeds\/seed\.php|cli\/migrate\.php|cli\/generate_db_grants\.php)/",
                    $cliContent
                );
                $hasCliGuard = str_contains($cliContent, 'CliGuard::assertCli()')
                    || str_contains($cliContent, "PHP_SAPI !== 'cli'");
                if (!$delegatesToGuarded && !$hasCliGuard) {
                    throw new RuntimeException("Security-Verstoß in '$relCli': Fehlender CLI-SAPI-Guard (CliGuard::assertCli()).");
                }
                if (str_contains($cliContent, "PHP_SAPI !== 'cli' && isset(\$_SERVER['REMOTE_ADDR'])")) {
                    throw new RuntimeException("Security-Verstoß in '$relCli': Auf REMOTE_ADDR abgeschwächter CLI-Guard.");
                }
                $this->assertions++;
            }
        }

        $appIter = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->rootDir . '/app', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($appIter as $appFile) {
            if (!$appFile instanceof \SplFileInfo || $appFile->getExtension() !== 'php') {
                continue;
            }
            $relApp = str_replace('\\', '/', substr($appFile->getPathname(), strlen($this->rootDir) + 1));
            $appContent = (string) file_get_contents($appFile->getPathname());
            if (preg_match("/Session::get\(\s*['\"]user_id['\"]\s*,\s*1\s*\)|Session::get\(\s*['\"]user_id['\"][^)]*\)\s*(?:\?:|\?\?)\s*1\b/", $appContent)) {
                throw new RuntimeException("Security-Verstoß in '$relApp': Fail-open Fallback auf user_id = 1.");
            }
            if (preg_match('/CURLOPT_SSL_VERIFYPEER\s*=>\s*(?:false|0)|CURLOPT_SSL_VERIFYHOST\s*=>\s*(?:false|0)\b/i', $appContent)) {
                throw new RuntimeException("Security-Verstoß in '$relApp': Deaktivierte TLS-Verifikation gefunden.");
            }
            if (preg_match('/Crypto::decrypt\([^;]+\)\s*\?\?\s*\$/', $appContent)) {
                throw new RuntimeException("Security-Verstoß in '$relApp': Fail-open Crypto::decrypt()-Fallback auf Chiffretext-Variable gefunden.");
            }
            if (preg_match('/Response::abort\(\s*[45]\d{2}\b/', $appContent)) {
                throw new RuntimeException("Security-Verstoß in '$relApp': Fehlerhafter Response::abort()-Aufruf ohne \$request als ersten Parameter.");
            }
            if (str_starts_with($relApp, 'app/Controllers/') && preg_match('/\$_FILES\s*\[/', $appContent)) {
                throw new RuntimeException("Security-Verstoß in '$relApp': Direkter \$_FILES-Zugriff im Controller gefunden (stets \$request->file() nutzen).");
            }
            if (preg_match('/\b(?:FROM|JOIN|INTO|UPDATE|TABLE)\s+[`"\[]?(?:irm_positions|irm_position_assignments)\b/i', $appContent, $mGhostTbl)) {
                throw new RuntimeException("Architekturverstoß (ARCH-03) in '$relApp': SQL-Verweis auf nicht-existierende Tabelle '{$mGhostTbl[0]}'.");
            }
            $this->assertions++;
        }

        // System-Admin-Isolation (`SEC-01`/`SEC-02`), Session-Schutz (`SEC-06`) & strenge KI-Timeouts (`AI-09`)
        $userRepoContent = (string) file_get_contents($this->rootDir . '/app/Repositories/UserRepository.php');
        if (preg_match('/function\s+countActiveAdmins\b.*?return\s+\(int\)/s', $userRepoContent, $mAdminCnt)) {
            $countAdminCode = (string) preg_replace('/\/\/[^\n]*|\/\*.*?\*\//s', '', $mAdminCnt[0]);
            if (str_contains($countAdminCode, 'base_role')) {
                throw new RuntimeException("Security-Verstoß (SEC-02): UserRepository::countActiveAdmins() darf niemals base_role zählen.");
            }
        }
        $userCtrlContent = (string) file_get_contents($this->rootDir . '/app/Controllers/Admin/UserController.php');
        if (preg_match('/function\s+resolveActorBaseRole\b.*?\n    \}/s', $userCtrlContent, $mActorRole)
            && !str_contains($mActorRole[0], "=== 'admin'")) {
            throw new RuntimeException("Security-Verstoß (SEC-01): UserController::resolveActorBaseRole() muss role_slug === 'admin' erzwingen.");
        }
        $indexPhpContent = (string) file_get_contents($this->rootDir . '/public/index.php');
        if (!str_contains($indexPhpContent, 'topology|blast-radius')) {
            throw new RuntimeException("Security-Verstoß (SEC-06): public/index.php darf /api/v1/cmdb/{id}/(topology|blast-radius) nicht von Session::start() ausschließen.");
        }
        require_once $this->rootDir . '/app/Core/Autoloader.php';
        \App\Core\Autoloader::register($this->rootDir);
        if (\App\Services\AiConfigurationService::MAX_SYNC_TIMEOUT_SECONDS > 5) {
            throw new RuntimeException("KI-Richtlinienverstoß (AI-09): MAX_SYNC_TIMEOUT_SECONDS darf maximal 5 Sekunden betragen.");
        }
        foreach (\App\Enums\AiTask::cases() as $aiTaskCase) {
            if ($aiTaskCase->defaultTimeoutSeconds() > 5) {
                throw new RuntimeException("KI-Richtlinienverstoß (AI-09): Standard-Timeout für '{$aiTaskCase->value}' überschreitet 5 Sekunden.");
            }
        }
        $llmViewContent = (string) file_get_contents($this->rootDir . '/views/admin/llm/index.php');
        if (preg_match('/name="timeout_seconds"[^>]*max="30"/', $llmViewContent)) {
            throw new RuntimeException("KI-Richtlinienverstoß (AI-09): views/admin/llm/index.php enthält noch max=\"30\" für timeout_seconds.");
        }
        $this->assertions += 6;

        foreach ([
            'app/Core/Response.php',
            'docker/apache-security.conf',
            'public/.htaccess',
            'public/web.config',
            'app/Services/BareMetalSetupService.php',
        ] as $cspRel) {
            $cspContent = (string) file_get_contents($this->rootDir . '/' . $cspRel);
            if (preg_match("/script-src[^;\n]*unsafe-inline/", $cspContent)) {
                throw new RuntimeException("Security-Verstoß in '$cspRel': Unerlaubtes 'unsafe-inline' in script-src.");
            }
            if (in_array($cspRel, ['docker/apache-security.conf', 'public/.htaccess', 'app/Services/BareMetalSetupService.php'], true)
                && preg_match('/Header\s+always\s+set\s+Content-Security-Policy\b/i', $cspContent)) {
                throw new RuntimeException("Security-Verstoß in '$cspRel': Apache nutzt 'Header always set Content-Security-Policy' statt 'Header setifempty'.");
            }
            if (in_array($cspRel, ['public/web.config', 'app/Services/BareMetalSetupService.php'], true)
                && preg_match('/<(?:remove|add)\s+name="Content-Security-Policy"/i', $cspContent)) {
                throw new RuntimeException("Security-Verstoß in '$cspRel': IIS setzt/entfernt Content-Security-Policy statisch in customHeaders statt bedingt via outboundRules.");
            }
            if ($cspRel === 'public/web.config'
                && (!str_contains($cspContent, 'RESPONSE_Content_Security_Policy') || !str_contains($cspContent, 'pattern="^$"'))) {
                throw new RuntimeException("Security-Verstoß in '$cspRel': IIS outboundRules-Fallback für RESPONSE_Content_Security_Policy fehlt.");
            }
            $this->assertions++;
        }

        // Welle-2-CI-Guardrails: kein NOW() in Repos/Services, kein UserRole::ADMIN DTO-Default,
        // keine TX in UserRepository, RateLimiter auf LlmApi & PasswordReset, keine Geistertabellen in TRANSFER_ORDER
        foreach (['app/Repositories', 'app/Services'] as $nowDir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->rootDir . '/' . $nowDir));
            foreach ($it as $f) {
                if (!$f->isFile() || $f->getExtension() !== 'php') {
                    continue;
                }
                $rel = str_replace($this->rootDir . '/', '', $f->getPathname());
                $stripped = (string) preg_replace('/\/\/[^\n]*|\/\*.*?\*\//s', '', (string) file_get_contents($f->getPathname()));
                if (preg_match('/\bNOW\s*\(\s*\)/', $stripped)) {
                    throw new RuntimeException("Multi-DBMS-Verstoß in '$rel': NOW() gefunden (parametrisierten UTC-Zeitstempel verwenden, ARCH-09).");
                }
            }
            $this->assertions++;
        }

        $dtoIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->rootDir . '/app/DTOs'));
        foreach ($dtoIt as $f) {
            if (!$f->isFile() || $f->getExtension() !== 'php') {
                continue;
            }
            $rel = str_replace($this->rootDir . '/', '', $f->getPathname());
            if (preg_match('/=\s*UserRole::ADMIN\b/', (string) file_get_contents($f->getPathname()))) {
                throw new RuntimeException("Security-Verstoß in '$rel': Unsicherer Default-Parameter '= UserRole::ADMIN' in DTO (SEC-03).");
            }
        }
        $this->assertions++;

        if (preg_match('/->beginTransaction\s*\(/', (string) file_get_contents($this->rootDir . '/app/Repositories/UserRepository.php'))) {
            throw new RuntimeException('Architektur-Verstoß: UserRepository darf keine beginTransaction()-Steuerung enthalten (ARCH-10).');
        }
        $this->assertions++;

        if (!str_contains((string) file_get_contents($this->rootDir . '/app/Controllers/Api/LlmApiController.php'), 'RateLimiter::attempt(')) {
            throw new RuntimeException('Security-Verstoß: LlmApiController vermisst RateLimiter::attempt() (AI-05).');
        }
        if (!str_contains((string) file_get_contents($this->rootDir . '/app/Controllers/PasswordResetController.php'), "RateLimiter::attempt('auth_reset_password'")) {
            throw new RuntimeException('Security-Verstoß: PasswordResetController::submitResetPassword vermisst RateLimiter::attempt() (SEC-12).');
        }
        if (preg_match('/echo\s+json_encode\s*\(/', (string) file_get_contents($this->rootDir . '/app/Controllers/Admin/OidcSecurityController.php'))) {
            throw new RuntimeException('Architektur-Verstoß: OidcSecurityController darf kein rohes echo json_encode() nutzen (ARCH-11).');
        }
        $bareMetalContent = (string) file_get_contents($this->rootDir . '/app/Services/BareMetalSetupService.php');
        if (str_contains($bareMetalContent, 'value="SAMEORIGIN"') || str_contains($bareMetalContent, "frame-ancestors 'self'")) {
            throw new RuntimeException("Security-Verstoß: BareMetalSetupService IIS-Fallback enthält veraltetes SAMEORIGIN/frame-ancestors 'self' (SEC-13).");
        }
        require_once $this->rootDir . '/app/Core/Autoloader.php';
        \App\Core\Autoloader::register($this->rootDir);
        $transferOrder = (new \App\Services\DatabaseMigrationService())->getTableTransferOrder();
        foreach (['data_transfer_profiles', 'data_transfer_logs', 'system_modules'] as $ghostTbl) {
            if (in_array($ghostTbl, $transferOrder, true)) {
                throw new RuntimeException("Multi-DBMS-Verstoß: Geistertabelle '{$ghostTbl}' in DatabaseMigrationService::TRANSFER_ORDER gefunden (ARCH-07).");
            }
        }
        $this->assertions += 5;

        foreach ([
            'deploy.sh',
            'docker-compose.yml',
            'docker-compose.prod.yml',
            'docker-compose.snap.yml',
            'Dockerfile',
        ] as $infraRel) {
            $infraPath = $this->rootDir . '/' . $infraRel;
            if (!is_file($infraPath)) {
                continue;
            }
            $infraContent = (string) file_get_contents($infraPath);
            if (preg_match('/mysql(?:admin)?\b[^\n]*\s-p[\"\']?\$/i', $infraContent)) {
                throw new RuntimeException("Security-Verstoß in '$infraRel': MySQL-Klartext-Passwort per CLI-Flag (-p\$...) gefunden (stets MYSQL_PWD verwenden).");
            }
            $this->assertions++;
        }
    }

    private function testI18nLanguagePacksIntegrity(): void
    {
        require_once $this->rootDir . '/app/Core/Autoloader.php';
        \App\Core\Autoloader::register($this->rootDir);
        \App\Core\LocaleRegistry::setBaseDir($this->rootDir . '/lang');

        $installed = \App\Core\LocaleRegistry::all();
        if (!isset($installed['de']) || !isset($installed['en'])) {
            throw new RuntimeException("i18n-Integritätsfehler: Referenzpakete 'de' und 'en' müssen unter lang/ installiert sein.");
        }
        $this->assertions++;

        $extractPlaceholders = static function (string $text): array {
            $vars = [];
            if (preg_match_all('/\{([a-zA-Z0-9_]+)(?:\s*,|\})/', $text, $m)) {
                foreach ($m[1] as $varName) {
                    $vars[$varName] = true;
                }
            }
            $list = array_keys($vars);
            sort($list);
            return $list;
        };

        $refFlat = [];
        foreach (\App\Core\LocaleRegistry::listDomains('de') as $domain) {
            foreach (\App\Core\Translator::flattenCatalog(\App\Core\LocaleRegistry::loadDomain('de', $domain)) as $k => $v) {
                $fullKey = $domain . '.' . $k;
                if (trim($v) === '') {
                    throw new RuntimeException("i18n-Integritätsfehler: Leerer Wert in lang/de/{$domain}.php für '{$fullKey}'.");
                }
                if (preg_match('/\b(Ihnen|Ihre|Ihrer|Ihren|Ihrem)\b/u', $v, $mSie)) {
                    throw new RuntimeException("i18n-Integritätsfehler: Formelle Anrede '{$mSie[1]}' in lang/de/{$domain}.php ('{$fullKey}').");
                }
                $refFlat[$fullKey] = $v;
                $this->assertions++;
            }
        }

        foreach ($installed as $code => $manifest) {
            if ($code === 'de' || !$manifest->strict) {
                continue;
            }
            $locFlat = [];
            foreach (\App\Core\LocaleRegistry::listDomains($code) as $domain) {
                foreach (\App\Core\Translator::flattenCatalog(\App\Core\LocaleRegistry::loadDomain($code, $domain)) as $k => $v) {
                    $locFlat[$domain . '.' . $k] = $v;
                }
            }
            foreach ($refFlat as $fullKey => $refVal) {
                if (!array_key_exists($fullKey, $locFlat) || trim($locFlat[$fullKey]) === '') {
                    throw new RuntimeException("i18n-Integritätsfehler: Fehlender oder leerer Schlüssel '{$fullKey}' in lang/{$code}.");
                }
                if ($extractPlaceholders($refVal) !== $extractPlaceholders($locFlat[$fullKey])) {
                    throw new RuntimeException("i18n-Integritätsfehler: Platzhalter-Abweichung für '{$fullKey}' in lang/{$code}.");
                }
                $this->assertions++;
            }
            foreach (array_keys($locFlat) as $extraKey) {
                if (!array_key_exists($extraKey, $refFlat)) {
                    throw new RuntimeException("i18n-Integritätsfehler: Verwaister Schlüssel '{$extraKey}' in lang/{$code}.");
                }
            }
        }

        // Vollständigkeit der englischen Kerndokumentation (docs/en/, F-075)
        foreach (\App\Services\DocumentationLocaleService::getExpectedTranslatedPaths()['all'] as $canonicalRel) {
            $absEnDoc = $this->rootDir . '/docs/en/' . $canonicalRel;
            $minBytes = match (true) {
                $canonicalRel === 'TECHNICAL_DOCUMENTATION.md' => 10000,
                in_array($canonicalRel, ['USER_MANUAL.md', 'ADMIN_MANUAL.md', 'PERMISSIONS.md', 'hardening.md'], true) => 5000,
                str_starts_with($canonicalRel, 'user_manual/') => 2000,
                default => 1500,
            };
            if (!is_file($absEnDoc) || (filesize($absEnDoc) ?: 0) < $minBytes) {
                throw new RuntimeException("i18n-Dokumentationsfehler: docs/en/{$canonicalRel} fehlt oder ist < {$minBytes} Bytes.");
            }
            $this->assertions++;
        }
    }

    private function testProjectVersionAndUnifiedDocumentationHeaders(): void
    {
        require_once $this->rootDir . '/app/Core/Autoloader.php';
        \App\Core\Autoloader::register($this->rootDir);

        $version = \App\Core\AppVersion::readFromFile(\App\Core\AppVersion::versionFilePath($this->rootDir));
        if ($version === null) {
            throw new RuntimeException('VERSION fehlt oder enthält kein gültiges SemVer.');
        }
        $this->assertions++;

        $changelogPath = $this->rootDir . '/CHANGELOG.md';
        if (!is_file($changelogPath)) {
            throw new RuntimeException('CHANGELOG.md existiert nicht.');
        }
        $changelogRaw = (string) file_get_contents($changelogPath);
        $changelogViolations = \App\Core\DocumentationHeaderValidator::validateChangelog($changelogRaw, $version);
        if ($changelogViolations !== []) {
            throw new RuntimeException('CHANGELOG.md-Validierungsfehler: ' . implode(' | ', $changelogViolations));
        }
        $this->assertions++;

        $managedDocs = \App\Core\DocumentationHeaderValidator::managedDocuments();
        if (count($managedDocs) < 86) {
            throw new RuntimeException('Erwartet wurden mindestens 86 verwaltete Dokumente, gefunden: ' . count($managedDocs));
        }
        $this->assertions++;

        foreach ($managedDocs as $docSpec) {
            $violations = \App\Core\DocumentationHeaderValidator::validateDocument(
                $this->rootDir,
                $docSpec['relativePath'],
                $docSpec['locale'],
                $version
            );
            if ($violations !== []) {
                throw new RuntimeException("Dokumentations-Kopfbereich-Verstoß: " . implode(' | ', $violations));
            }
            $this->assertions++;
        }
    }

    private function testMkdocsPortalLinksAndAnchorsIntegrity(): void
    {
        $prepareDocsScript = $this->rootDir . '/website/prepare_docs.py';
        if (!is_file($prepareDocsScript)) {
            throw new RuntimeException('website/prepare_docs.py existiert nicht.');
        }
        $this->assertions++;

        if (!function_exists('proc_open')) {
            throw new RuntimeException('proc_open() ist erforderlich, um website/prepare_docs.py --check zu testen.');
        }

        $runProcess = static function (array $cmd, string $cwd): array {
            $stdoutTmp = tmpfile();
            $stderrTmp = tmpfile();
            if ($stdoutTmp === false || $stderrTmp === false) {
                return [-1, '', 'tmpfile() fehlgeschlagen.'];
            }
            $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => $stdoutTmp, 2 => $stderrTmp], $pipes, $cwd);
            if (!is_resource($proc)) {
                fclose($stdoutTmp);
                fclose($stderrTmp);
                return [-1, '', 'proc_open() fehlgeschlagen.'];
            }
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            $exitCode = proc_close($proc);
            rewind($stdoutTmp);
            rewind($stderrTmp);
            $stdout = (string) stream_get_contents($stdoutTmp);
            $stderr = (string) stream_get_contents($stderrTmp);
            fclose($stdoutTmp);
            fclose($stderrTmp);
            return [$exitCode, $stdout, $stderr];
        };

        $pythonCandidates = PHP_OS_FAMILY === 'Windows'
            ? [['py', '-3'], ['python'], ['python3']]
            : [['python3'], ['python']];

        $pythonCmd = null;
        foreach ($pythonCandidates as $candidate) {
            [$verExit, $verOut, $verErr] = $runProcess(array_merge($candidate, ['--version']), $this->rootDir);
            if ($verExit === 0 && str_starts_with(trim($verOut !== '' ? $verOut : $verErr), 'Python 3.')) {
                $pythonCmd = $candidate;
                break;
            }
        }
        if ($pythonCmd === null) {
            throw new RuntimeException('Python 3 wurde nicht gefunden (erforderlich für website/prepare_docs.py --check).');
        }
        $this->assertions++;

        $siteSrcDir = $this->rootDir . '/site_src';
        $existedBefore = is_dir($siteSrcDir);
        $markerFile = $siteSrcDir . '/de/index.md';
        $markerMtimeBefore = is_file($markerFile) ? filemtime($markerFile) : null;

        [$prepExit, $prepOut, $prepErr] = $runProcess(
            array_merge($pythonCmd, [$prepareDocsScript, '--check']),
            $this->rootDir
        );
        if ($prepExit !== 0) {
            throw new RuntimeException("website/prepare_docs.py --check fehlgeschlagen: " . trim($prepErr !== '' ? $prepErr : $prepOut));
        }
        $this->assertions++;

        if (!str_contains($prepOut, '[DE]') || !str_contains($prepOut, '[EN]') || !str_contains($prepOut, '--check')) {
            throw new RuntimeException('website/prepare_docs.py --check lieferte nicht die erwartete DE/EN-Prüfausgabe.');
        }
        $this->assertions++;

        // --check darf site_src/ im Arbeitsverzeichnis weder neu anlegen noch überschreiben
        if (!$existedBefore && is_dir($siteSrcDir)) {
            throw new RuntimeException('website/prepare_docs.py --check hat unerwartet site_src/ im Repository angelegt.');
        }
        if ($markerMtimeBefore !== null && is_file($markerFile) && filemtime($markerFile) !== $markerMtimeBefore) {
            throw new RuntimeException('website/prepare_docs.py --check hat bestehende Dateien in site_src/ modifiziert.');
        }
        $this->assertions++;

        // Pre-Commit-Hook und CI-Workflow müssen die MkDocs-Prüfung verankern
        $preCommit = (string) file_get_contents($this->rootDir . '/.githooks/pre-commit');
        foreach (['website/prepare_docs.py --check', 'mkdocs', 'website/', 'CHANGELOG\.md'] as $needle) {
            if (!str_contains($preCommit, $needle)) {
                throw new RuntimeException(".githooks/pre-commit vermisst MkDocs-Prüfungsbestandteil '{$needle}'.");
            }
            $this->assertions++;
        }

        $docCheckWf = (string) file_get_contents($this->rootDir . '/.github/workflows/documentation-check.yml');
        foreach (['verify-mkdocs-site:', 'website/prepare_docs.py', 'mkdocs build --config-file mkdocs.yml --clean --strict', 'mkdocs build --config-file mkdocs.en.yml --clean --strict'] as $needle) {
            if (!str_contains($docCheckWf, $needle)) {
                throw new RuntimeException(".github/workflows/documentation-check.yml vermisst MkDocs-Prüfungsbestandteil '{$needle}'.");
            }
            $this->assertions++;
        }
    }

    private function testImportExportSchemaSyncAndCoverage(): void
    {
        require_once $this->rootDir . '/app/Core/Autoloader.php';
        \App\Core\Autoloader::register($this->rootDir);

        $res = \App\Core\ImportExportSchemaSyncValidator::validate($this->rootDir);
        if (!$res['ok']) {
            throw new RuntimeException(
                "Import-/Export-Schema-Sync fehlgeschlagen:\n - " . implode("\n - ", $res['violations'])
            );
        }
        $this->assertions++;

        if (($res['stats']['domains'] ?? 0) < 7 || ($res['stats']['entities'] ?? 0) < 16 || ($res['stats']['columns_checked'] ?? 0) < 150) {
            throw new RuntimeException('ImportExportSchemaSyncValidator hat unerwartet niedrige Abdeckungszahlen geliefert.');
        }
        $this->assertions++;
    }
}
