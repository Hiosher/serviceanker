<?php
declare(strict_types=1);

/**
 * ServiceAnker – Documentation Integrity Verifier (Documentation-as-Code)
 *
 * Stellt sicher, dass bei Code- und Architektur-Änderungen die technische
 * Gesamtdokumentation in docs/TECHNICAL_DOCUMENTATION.md, das Administrator-Handbuch
 * in docs/ADMIN_MANUAL.md sowie das Benutzer-Handbuch in docs/USER_MANUAL.md
 * stets synchron gehalten werden.
 *
 * Prüfkriterien:
 * 1. Existenz & Mindestgröße von docs/TECHNICAL_DOCUMENTATION.md
 * 2. Vollständige Erfassung aller SQL-Migrationen (database/migrations/*.sql)
 * 3. Vollständige Erfassung aller CLI-Worker & Cronjobs (cli/*.php)
 * 4. Vollständige Erfassung aller Services (app/Services/*.php)
 * 5. Vollständige Erfassung aller Umgebungsvariablen (.env.example)
 * 6. Existenz & vollständige Erfassung aller Admin-Controller in docs/ADMIN_MANUAL.md
 * 7. Existenz & vollständige Erfassung aller Fach-Controller in docs/USER_MANUAL.md
 * 8. Vollständige Erfassung aller Feature-Spezifikationen (docs/features/*.md) in docs/roadmap.md
 * 9. Konsistenz & Aktualität der Verzeichnisstruktur (docs/FolderTree.md) via bin/generate_folder_tree.php
 * 10. Existenz & vollständige Erfassung aller RBAC-Berechtigungen in docs/PERMISSIONS.md
 *
 * Exit-Codes:
 * 0 = Alle Prüfungen erfolgreich bestanden
 * 1 = Mindestens ein Dokumentationsmangel festgestellt
 */

$rootDir = dirname(__DIR__);
$techDocPath  = $rootDir . '/docs/TECHNICAL_DOCUMENTATION.md';
$adminDocPath = $rootDir . '/docs/ADMIN_MANUAL.md';
$userDocPath  = $rootDir . '/docs/USER_MANUAL.md';
$roadmapPath  = $rootDir . '/docs/roadmap.md';
$permDocPath  = $rootDir . '/docs/PERMISSIONS.md';

$errors = [];
$checksPassed = 0;

echo "=========================================================" . PHP_EOL;
echo " ServiceAnker – Documentation Integrity Verification     " . PHP_EOL;
echo "=========================================================" . PHP_EOL . PHP_EOL;

// 1. Prüfe Existenz der technischen Gesamtdokumentation
if (!file_exists($techDocPath)) {
    echo "[FAIL] docs/TECHNICAL_DOCUMENTATION.md wurde nicht gefunden!" . PHP_EOL;
    exit(1);
}

$techDocContent = (string) file_get_contents($techDocPath);
if (strlen($techDocContent) < 1000) {
    echo "[FAIL] docs/TECHNICAL_DOCUMENTATION.md ist auffällig kurz (< 1000 Bytes)!" . PHP_EOL;
    exit(1);
}
echo "[OK] Technische Gesamtdokumentation vorhanden (" . number_format(strlen($techDocContent), 0, ',', '.') . " Bytes)." . PHP_EOL;
$checksPassed++;

// 2. Prüfe SQL-Migrationen
$migrations = glob($rootDir . '/database/migrations/*.sql');
$missingMigrations = [];
if ($migrations !== false) {
    foreach ($migrations as $migrationFile) {
        $basename = basename($migrationFile);
        if (strpos($techDocContent, $basename) === false) {
            $missingMigrations[] = $basename;
        }
    }
}
if (!empty($missingMigrations)) {
    $errors[] = "Fehlende Dokumentation in docs/TECHNICAL_DOCUMENTATION.md für folgende SQL-Migrationen:\n  - " . implode("\n  - ", $missingMigrations);
} else {
    echo "[OK] Alle " . count($migrations ?: []) . " SQL-Migrationen sind dokumentiert." . PHP_EOL;
    $checksPassed++;
}

// 3. Prüfe CLI-Worker & Skripte
$cliFiles = glob($rootDir . '/cli/*.php');
$missingCli = [];
if ($cliFiles !== false) {
    foreach ($cliFiles as $cliFile) {
        $basename = basename($cliFile);
        if (strpos($techDocContent, $basename) === false) {
            $missingCli[] = $basename;
        }
    }
}
if (!empty($missingCli)) {
    $errors[] = "Fehlende Dokumentation in docs/TECHNICAL_DOCUMENTATION.md für folgende CLI-Skripte:\n  - " . implode("\n  - ", $missingCli);
} else {
    echo "[OK] Alle " . count($cliFiles ?: []) . " CLI-Skripte sind dokumentiert." . PHP_EOL;
    $checksPassed++;
}

// 4. Prüfe Domain-Services (Top-Level app/Services/*.php)
$serviceFiles = glob($rootDir . '/app/Services/*.php');
$missingServices = [];
if ($serviceFiles !== false) {
    foreach ($serviceFiles as $serviceFile) {
        $className = basename($serviceFile, '.php');
        if (strpos($techDocContent, $className) === false) {
            $missingServices[] = $className;
        }
    }
}
if (!empty($missingServices)) {
    $errors[] = "Fehlende Dokumentation in docs/TECHNICAL_DOCUMENTATION.md für folgende Services:\n  - " . implode("\n  - ", $missingServices);
} else {
    echo "[OK] Alle " . count($serviceFiles ?: []) . " Domain-Services sind dokumentiert." . PHP_EOL;
    $checksPassed++;
}

// 5. Prüfe Umgebungsvariablen aus .env.example
$envExamplePath = $rootDir . '/.env.example';
$missingEnvVars = [];
if (file_exists($envExamplePath)) {
    $envLines = file($envExamplePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($envLines as $line) {
        $line = trim($line);
        if (str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        $parts = explode('=', $line, 2);
        $varName = trim($parts[0]);
        if ($varName !== '' && strpos($techDocContent, $varName) === false) {
            $missingEnvVars[] = $varName;
        }
    }
}
if (!empty($missingEnvVars)) {
    $errors[] = "Fehlende Dokumentation in docs/TECHNICAL_DOCUMENTATION.md für folgende Umgebungsvariablen (.env.example):\n  - " . implode("\n  - ", $missingEnvVars);
} else {
    echo "[OK] Alle Umgebungsvariablen aus .env.example sind dokumentiert." . PHP_EOL;
    $checksPassed++;
}

// 6. Prüfe Administrator-Handbuch (docs/ADMIN_MANUAL.md) & Admin-Controller
if (!file_exists($adminDocPath)) {
    $errors[] = "docs/ADMIN_MANUAL.md wurde nicht gefunden!";
} else {
    $adminDocContent = (string) file_get_contents($adminDocPath);
    if (strlen($adminDocContent) < 5000) {
        $errors[] = "docs/ADMIN_MANUAL.md ist unvollständig oder auffällig kurz (< 5.000 Bytes)!";
    } else {
        $adminControllers = glob($rootDir . '/app/Controllers/Admin/*.php');
        $missingAdminControllers = [];
        if ($adminControllers !== false) {
            foreach ($adminControllers as $ctrlFile) {
                $ctrlName = basename($ctrlFile, '.php');
                if (strpos($adminDocContent, $ctrlName) === false) {
                    $missingAdminControllers[] = $ctrlName;
                }
            }
        }
        if (!empty($missingAdminControllers)) {
            $errors[] = "Fehlende Dokumentation in docs/ADMIN_MANUAL.md für folgende Admin-Controller:\n  - " . implode("\n  - ", $missingAdminControllers);
        } else {
            echo "[OK] Administrator-Handbuch vorhanden (" . number_format(strlen($adminDocContent), 0, ',', '.') . " Bytes) und alle " . count($adminControllers ?: []) . " Admin-Controller sind dokumentiert." . PHP_EOL;
            $checksPassed++;
        }
    }
}

// 7. Prüfe Benutzer-Handbuch (docs/USER_MANUAL.md), modulare Handbücher (docs/user_manual/) & Fach-Controller
if (!file_exists($userDocPath)) {
    $errors[] = "docs/USER_MANUAL.md wurde nicht gefunden!";
} else {
    $userDocContent = (string) file_get_contents($userDocPath);
    if (strlen($userDocContent) < 5000) {
        $errors[] = "docs/USER_MANUAL.md ist unvollständig oder auffällig kurz (< 5.000 Bytes)!";
    } else {
        $coreControllers = glob($rootDir . '/app/Controllers/*.php');
        $missingCoreControllers = [];
        if ($coreControllers !== false) {
            foreach ($coreControllers as $ctrlFile) {
                $ctrlName = basename($ctrlFile, '.php');
                if (strpos($userDocContent, $ctrlName) === false) {
                    $missingCoreControllers[] = $ctrlName;
                }
            }
        }

        // Modulare Rollen-Handbücher prüfen
        $requiredSubManuals = [
            'docs/user_manual/01_requester_guide.md' => 'Leitfaden für Endanwender (Self-Service)',
            'docs/user_manual/02_agent_guide.md' => 'Handbuch für Bearbeiter & Support-Teams',
            'docs/user_manual/03_approver_guide.md' => 'Leitfaden für Freigabeberechtigte & Manager',
            'docs/user_manual/04_itil_specialist_guide.md' => 'Handbuch für ITIL-Spezialisten & Revisoren',
        ];
        $missingSubManuals = [];
        $allSubManualsContent = '';
        foreach ($requiredSubManuals as $relSubPath => $desc) {
            $subPath = $rootDir . '/' . $relSubPath;
            if (!file_exists($subPath) || (filesize($subPath) ?: 0) < 2000) {
                $missingSubManuals[] = "$relSubPath ($desc)";
            } else {
                $allSubManualsContent .= "\n" . (string) file_get_contents($subPath);
            }
        }

        $missingInSubManuals = [];
        if ($coreControllers !== false) {
            foreach ($coreControllers as $ctrlFile) {
                $ctrlName = basename($ctrlFile, '.php');
                if (strpos($allSubManualsContent, $ctrlName) === false) {
                    $missingInSubManuals[] = $ctrlName;
                }
            }
        }

        if (!empty($missingCoreControllers)) {
            $errors[] = "Fehlende Dokumentation in docs/USER_MANUAL.md für folgende Fach-Controller:\n  - " . implode("\n  - ", $missingCoreControllers);
        } elseif (!empty($missingSubManuals)) {
            $errors[] = "Fehlende oder unvollständige modulare Benutzer-Handbücher in docs/user_manual/:\n  - " . implode("\n  - ", $missingSubManuals);
        } elseif (!empty($missingInSubManuals)) {
            $errors[] = "Fehlende Dokumentation in den modularen Rollen-Handbüchern (docs/user_manual/*.md) für folgende Fach-Controller:\n  - " . implode("\n  - ", $missingInSubManuals);
        } else {
            echo "[OK] Benutzer-Handbuch vorhanden (" . number_format(strlen($userDocContent), 0, ',', '.') . " Bytes), 4 modulare Rollen-Handbücher verifiziert und alle " . count($coreControllers ?: []) . " Fach-Controller sind vollständig in Gesamtreferenz & Rollen-Handbüchern dokumentiert." . PHP_EOL;
            $checksPassed++;
        }
    }
}

// 8. Prüfe Roadmap (docs/roadmap.md) & Feature-Dokumente (docs/features/*.md)
if (!file_exists($roadmapPath)) {
    $errors[] = "docs/roadmap.md wurde nicht gefunden!";
} else {
    $roadmapContent = (string) file_get_contents($roadmapPath);
    $featureFiles = glob($rootDir . '/docs/features/*.md');
    $missingRoadmapFeatures = [];
    if ($featureFiles !== false) {
        foreach ($featureFiles as $featureFile) {
            $basename = basename($featureFile);
            if ($basename === '_template.md') {
                continue;
            }
            if (strpos($roadmapContent, $basename) === false) {
                $missingRoadmapFeatures[] = $basename;
            }
        }
    }
    if (!empty($missingRoadmapFeatures)) {
        $errors[] = "Fehlende Erfassung in docs/roadmap.md für folgende Feature-Spezifikationen:\n  - " . implode("\n  - ", $missingRoadmapFeatures);
    } else {
        $featureCount = count($featureFiles ?: []) - 1;
        echo "[OK] Roadmap vorhanden (" . number_format(strlen($roadmapContent), 0, ',', '.') . " Bytes) und alle {$featureCount} Feature-Spezifikationen sind in docs/roadmap.md erfasst." . PHP_EOL;
        $checksPassed++;
    }
}

// 9. Prüfe Projekt- und Verzeichnisstruktur (docs/FolderTree.md)
$treePath = $rootDir . '/docs/FolderTree.md';
require_once __DIR__ . '/generate_folder_tree.php';
$treeGenerator = new FolderTreeGenerator($rootDir);

if (!file_exists($treePath)) {
    $errors[] = "docs/FolderTree.md wurde nicht gefunden! Bitte führen Sie 'php bin/generate_folder_tree.php' aus.";
} elseif (!$treeGenerator->isUpToDate()) {
    $errors[] = "docs/FolderTree.md ist nicht aktuell! Bitte führen Sie 'php bin/generate_folder_tree.php' aus.";
} else {
    $treeSize = filesize($treePath) ?: 0;
    echo "[OK] Verzeichnisstruktur (docs/FolderTree.md) vorhanden (" . number_format($treeSize, 0, ',', '.') . " Bytes) und auf dem neuesten Stand." . PHP_EOL;
    $checksPassed++;
}

// 10. Prüfe Berechtigungs-Referenz (docs/PERMISSIONS.md) gegen alle definierten Permissions
if (!file_exists($permDocPath)) {
    $errors[] = "docs/PERMISSIONS.md wurde nicht gefunden!";
} else {
    $permDocContent = (string) file_get_contents($permDocPath);
    if (strlen($permDocContent) < 5000) {
        $errors[] = "docs/PERMISSIONS.md ist unvollständig oder auffällig kurz (< 5.000 Bytes)!";
    } else {
        $definedPermissions = [];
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
        $seederFile = $rootDir . '/database/seeds/DatabaseSeeder.php';
        if (file_exists($seederFile)) {
            $seederContent = (string) file_get_contents($seederFile);
            if (preg_match_all("/\[\s*'slug'\s*=>\s*'([^']+)'\s*,\s*'module'\s*=>\s*'([^']+)'\s*,\s*'description'\s*=>\s*'([^']+)'\s*\]/", $seederContent, $rows, PREG_SET_ORDER)) {
                foreach ($rows as $r) {
                    $definedPermissions[$r[1]] = true;
                }
            }
        }
        ksort($definedPermissions);
        $missingPerms = [];
        foreach (array_keys($definedPermissions) as $permSlug) {
            if (!str_contains($permDocContent, $permSlug)) {
                $missingPerms[] = $permSlug;
            }
        }
        if (!empty($missingPerms)) {
            $errors[] = "Fehlende Dokumentation in docs/PERMISSIONS.md für folgende Berechtigungs-Slugs:\n  - " . implode("\n  - ", $missingPerms);
        } else {
            echo "[OK] Berechtigungs-Referenz (docs/PERMISSIONS.md) vorhanden (" . number_format(strlen($permDocContent), 0, ',', '.') . " Bytes) und alle " . count($definedPermissions) . " RBAC-Berechtigungen sind dokumentiert." . PHP_EOL;
            $checksPassed++;
        }
    }
}

echo PHP_EOL;

// Auswertung
if (!empty($errors)) {
    echo "=========================================================" . PHP_EOL;
    echo " [FEHLER] DOKUMENTATION IST NICHT AKTUELL!              " . PHP_EOL;
    echo "=========================================================" . PHP_EOL;
    foreach ($errors as $error) {
        echo $error . PHP_EOL . PHP_EOL;
    }
    echo "Bitte aktualisieren Sie 'docs/TECHNICAL_DOCUMENTATION.md', 'docs/ADMIN_MANUAL.md', 'docs/USER_MANUAL.md' bzw. 'docs/roadmap.md', bevor Sie Änderungen committen." . PHP_EOL;
    exit(1);
}

echo "=========================================================" . PHP_EOL;
echo " [ERFOLG] Alle $checksPassed Prüfungen bestanden! Gesamtdokumentation, Handbücher & Roadmap sind synchron." . PHP_EOL;
echo "=========================================================" . PHP_EOL;
exit(0);
