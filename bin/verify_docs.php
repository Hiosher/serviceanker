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
 * 6. Existenz & vollständige Erfassung aller Admin-Controller in docs/ADMIN_MANUAL.md & docs/en/ADMIN_MANUAL.md
 * 7. Existenz & vollständige Erfassung aller Fach-Controller in docs/USER_MANUAL.md & docs/en/USER_MANUAL.md
 * 8. Vollständige Erfassung aller Feature-Spezifikationen (docs/features/*.md) in docs/roadmap.md
 * 9. Konsistenz & Aktualität der Verzeichnisstruktur (docs/FolderTree.md) via bin/generate_folder_tree.php
 * 10. Existenz & vollständige Erfassung aller RBAC-Berechtigungen in docs/PERMISSIONS.md & docs/en/PERMISSIONS.md
 * 11. Einhaltung der GUI- & View-Richtlinien (docs/gui_guidelines.md) über alle PHP-Views unter views/
 * 12. Einhaltung zentraler Security- & Code-Hardening-Invarianten (CLI-Guards, Fail-Closed-Session, TLS-Verifikation, Strikte CSP)
 * 13. Integrität der i18n-Sprachpakete (lang/{locale}/) sowie der lokalisierten Kerndokumentation (docs/en/)
 * 14. Einheitlicher Dokumentations-Kopfbereich (4-Zeilen-Schema DE & EN), zentrale Projektversion (VERSION <-> CHANGELOG.md) & Querverweis-Integrität
 * 15. Vollständige Link-, Anker- & Navigations-Integrität des zweisprachigen MkDocs-Portals (DE & EN, website/prepare_docs.py --check)
 *
 * Exit-Codes:
 * 0 = Alle Prüfungen erfolgreich bestanden
 * 1 = Mindestens ein Dokumentationsmangel festgestellt
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();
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

// 4. Prüfe Domain-Services (inkl. Unterverzeichnisse) sowie API-/IRM-Controller in TECHNICAL_DOCUMENTATION.md
$serviceFiles = array_merge(
    glob($rootDir . '/app/Services/*.php') ?: [],
    glob($rootDir . '/app/Services/*/*.php') ?: [],
    glob($rootDir . '/app/Controllers/Api/*.php') ?: [],
    glob($rootDir . '/app/Controllers/Irm/*.php') ?: []
);
$missingServices = [];
foreach ($serviceFiles as $serviceFile) {
    $className = basename($serviceFile, '.php');
    if (strpos($techDocContent, $className) === false) {
        $missingServices[] = $className;
    }
}
if (!empty($missingServices)) {
    $errors[] = "Fehlende Dokumentation in docs/TECHNICAL_DOCUMENTATION.md für folgende Services / API- / IRM-Controller:\n  - " . implode("\n  - ", $missingServices);
} else {
    echo "[OK] Alle " . count($serviceFiles) . " Domain-Services, Sub-Services sowie API- und IRM-Controller sind dokumentiert." . PHP_EOL;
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

// 6. Prüfe Administrator-Handbuch (docs/ADMIN_MANUAL.md), Admin-Modulhandbücher (docs/modules/admin/) & Admin-Controller
require_once $rootDir . '/app/Enums/SystemModule.php';
$expectedModuleBasenames = ['00_base.md'];
foreach (\App\Enums\SystemModule::cases() as $modCase) {
    $expectedModuleBasenames[] = $modCase->manualBasename();
}

if (!file_exists($adminDocPath)) {
    $errors[] = "docs/ADMIN_MANUAL.md wurde nicht gefunden!";
} else {
    $adminDocContent = (string) file_get_contents($adminDocPath);
    if (strlen($adminDocContent) < 5000) {
        $errors[] = "docs/ADMIN_MANUAL.md ist unvollständig oder auffällig kurz (< 5.000 Bytes)!";
    } else {
        $adminControllers = array_merge(
            glob($rootDir . '/app/Controllers/Admin/*.php') ?: [],
            glob($rootDir . '/app/Controllers/Irm/*.php') ?: []
        );
        $missingAdminControllers = [];
        foreach ($adminControllers as $ctrlFile) {
            $ctrlName = basename($ctrlFile, '.php');
            if (strpos($adminDocContent, $ctrlName) === false) {
                $missingAdminControllers[] = $ctrlName;
            }
        }

        $missingAdminModManuals = [];
        $allAdminModManualsContent = '';
        foreach ($expectedModuleBasenames as $modBase) {
            $relModPath = 'docs/modules/admin/' . $modBase;
            $absModPath = $rootDir . '/' . $relModPath;
            if (!file_exists($absModPath) || (filesize($absModPath) ?: 0) < 1500) {
                $missingAdminModManuals[] = $relModPath . ' (fehlt oder < 1.500 Bytes)';
            } else {
                $allAdminModManualsContent .= "\n" . (string) file_get_contents($absModPath);
            }
            if (strpos($adminDocContent, 'modules/admin/' . $modBase) === false) {
                $missingAdminModManuals[] = $relModPath . ' (nicht in docs/ADMIN_MANUAL.md verlinkt)';
            }
        }

        $missingCtrlInAdminModManuals = [];
        foreach ($adminControllers as $ctrlFile) {
            $ctrlName = basename($ctrlFile, '.php');
            if (strpos($allAdminModManualsContent, $ctrlName) === false) {
                $missingCtrlInAdminModManuals[] = $ctrlName;
            }
        }

        // Interne Entwicklungs-IDs (F-0XX, ADR-0XX, features/XXX-...) sind in Leser-Handbüchern unzulässig (DE & EN)
        $internalRefPattern = '/\b(?:F-\d{2,3}|ADR-\d{2,3})\b|features\/\d{3}-/';
        $adminManualInternalRefs = [];
        $adminManualFilesToScan = array_merge(
            ['docs/ADMIN_MANUAL.md' => $adminDocContent],
            array_combine(
                array_map(static fn (string $b): string => 'docs/modules/admin/' . $b, $expectedModuleBasenames),
                array_map(static fn (string $b): string => file_exists($rootDir . '/docs/modules/admin/' . $b) ? (string) file_get_contents($rootDir . '/docs/modules/admin/' . $b) : '', $expectedModuleBasenames)
            )
        );

        // Englische Admin-Handbücher (docs/en/ADMIN_MANUAL.md & docs/en/modules/admin/*.md) prüfen (F-075)
        $enAdminDocPath = $rootDir . '/docs/en/ADMIN_MANUAL.md';
        $enAdminErrors = [];
        if (!file_exists($enAdminDocPath) || (filesize($enAdminDocPath) ?: 0) < 5000) {
            $enAdminErrors[] = 'docs/en/ADMIN_MANUAL.md fehlt oder ist < 5.000 Bytes';
        } else {
            $enAdminDocContent = (string) file_get_contents($enAdminDocPath);
            $adminManualFilesToScan['docs/en/ADMIN_MANUAL.md'] = $enAdminDocContent;
            foreach ($adminControllers as $ctrlFile) {
                $ctrlName = basename($ctrlFile, '.php');
                if (strpos($enAdminDocContent, $ctrlName) === false) {
                    $enAdminErrors[] = "Controller '$ctrlName' fehlt in docs/en/ADMIN_MANUAL.md";
                }
            }
            $allEnAdminModContent = '';
            foreach ($expectedModuleBasenames as $modBase) {
                $relEnModPath = 'docs/en/modules/admin/' . $modBase;
                $absEnModPath = $rootDir . '/' . $relEnModPath;
                if (!file_exists($absEnModPath) || (filesize($absEnModPath) ?: 0) < 1500) {
                    $enAdminErrors[] = $relEnModPath . ' (fehlt oder < 1.500 Bytes)';
                } else {
                    $enModText = (string) file_get_contents($absEnModPath);
                    $allEnAdminModContent .= "\n" . $enModText;
                    $adminManualFilesToScan[$relEnModPath] = $enModText;
                }
                if (strpos($enAdminDocContent, 'modules/admin/' . $modBase) === false) {
                    $enAdminErrors[] = $relEnModPath . ' (nicht in docs/en/ADMIN_MANUAL.md verlinkt)';
                }
            }
            foreach ($adminControllers as $ctrlFile) {
                $ctrlName = basename($ctrlFile, '.php');
                if (strpos($allEnAdminModContent, $ctrlName) === false) {
                    $enAdminErrors[] = "Controller '$ctrlName' fehlt in docs/en/modules/admin/*.md";
                }
            }
        }

        foreach ($adminManualFilesToScan as $relPath => $content) {
            if (preg_match_all($internalRefPattern, $content, $refMatches)) {
                $samples = array_slice(array_values(array_unique($refMatches[0])), 0, 5);
                $adminManualInternalRefs[] = $relPath . ' (' . implode(', ', $samples) . ')';
            }
        }

        if (!empty($missingAdminControllers)) {
            $errors[] = "Fehlende Dokumentation in docs/ADMIN_MANUAL.md für folgende Admin-/IRM-Controller:\n  - " . implode("\n  - ", $missingAdminControllers);
        } elseif (!empty($missingAdminModManuals)) {
            $errors[] = "Fehlende oder unvollständige Admin-Modulhandbücher (docs/modules/admin/):\n  - " . implode("\n  - ", $missingAdminModManuals);
        } elseif (!empty($missingCtrlInAdminModManuals)) {
            $errors[] = "Fehlende Dokumentation in den Admin-Modulhandbüchern (docs/modules/admin/*.md) für folgende Admin-/IRM-Controller:\n  - " . implode("\n  - ", $missingCtrlInAdminModManuals);
        } elseif (!empty($enAdminErrors)) {
            $errors[] = "Fehlende oder unvollständige englische Admin-Handbücher (docs/en/):\n  - " . implode("\n  - ", array_slice($enAdminErrors, 0, 25));
        } elseif (!empty($adminManualInternalRefs)) {
            $errors[] = "Interne Entwicklungs-Referenzen (F-0XX, ADR-0XX, features/XXX-...) in Admin-Handbüchern (DE/EN) gefunden (für Leser verwirrend; bitte entfernen):\n  - " . implode("\n  - ", $adminManualInternalRefs);
        } else {
            echo "[OK] Administrator-Handbuch DE & EN vorhanden (" . number_format(strlen($adminDocContent), 0, ',', '.') . " Bytes DE), 32 Admin-Modulhandbücher (DE/EN) verifiziert, frei von internen F-/ADR-IDs und alle " . count($adminControllers) . " Admin- & IRM-Controller sind dokumentiert." . PHP_EOL;
            $checksPassed++;
        }
    }
}

// 7. Prüfe Benutzer-Handbuch (docs/USER_MANUAL.md), Rollen-Handbücher (docs/user_manual/), Benutzer-Modulhandbücher (docs/modules/user/) & Fach-/IRM-Controller
if (!file_exists($userDocPath)) {
    $errors[] = "docs/USER_MANUAL.md wurde nicht gefunden!";
} else {
    $userDocContent = (string) file_get_contents($userDocPath);
    if (strlen($userDocContent) < 5000) {
        $errors[] = "docs/USER_MANUAL.md ist unvollständig oder auffällig kurz (< 5.000 Bytes)!";
    } else {
        $coreControllers = array_merge(
            glob($rootDir . '/app/Controllers/*.php') ?: [],
            glob($rootDir . '/app/Controllers/Irm/*.php') ?: []
        );
        $missingCoreControllers = [];
        foreach ($coreControllers as $ctrlFile) {
            $ctrlName = basename($ctrlFile, '.php');
            if (strpos($userDocContent, $ctrlName) === false) {
                $missingCoreControllers[] = $ctrlName;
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

        // 16 Benutzer-Modulhandbücher (docs/modules/user/) prüfen
        $missingUserModManuals = [];
        $allUserModManualsContent = '';
        foreach ($expectedModuleBasenames as $modBase) {
            $relModPath = 'docs/modules/user/' . $modBase;
            $absModPath = $rootDir . '/' . $relModPath;
            if (!file_exists($absModPath) || (filesize($absModPath) ?: 0) < 1500) {
                $missingUserModManuals[] = $relModPath . ' (fehlt oder < 1.500 Bytes)';
            } else {
                $allUserModManualsContent .= "\n" . (string) file_get_contents($absModPath);
            }
            if (strpos($userDocContent, 'modules/user/' . $modBase) === false) {
                $missingUserModManuals[] = $relModPath . ' (nicht in docs/USER_MANUAL.md verlinkt)';
            }
        }

        $missingCtrlInUserModManuals = [];
        foreach ($coreControllers as $ctrlFile) {
            $ctrlName = basename($ctrlFile, '.php');
            if (strpos($allUserModManualsContent, $ctrlName) === false) {
                $missingCtrlInUserModManuals[] = $ctrlName;
            }
        }

        // Interne Entwicklungs-IDs (F-0XX, ADR-0XX, features/XXX-...) sind in Leser-Handbüchern unzulässig (DE & EN)
        $internalRefPattern = '/\b(?:F-\d{2,3}|ADR-\d{2,3})\b|features\/\d{3}-/';
        $userManualInternalRefs = [];
        $userManualFilesToScan = ['docs/USER_MANUAL.md' => $userDocContent];
        foreach (array_keys($requiredSubManuals) as $relSubPath) {
            $absSub = $rootDir . '/' . $relSubPath;
            $userManualFilesToScan[$relSubPath] = file_exists($absSub) ? (string) file_get_contents($absSub) : '';
        }
        foreach ($expectedModuleBasenames as $modBase) {
            $relModPath = 'docs/modules/user/' . $modBase;
            $absModPath = $rootDir . '/' . $relModPath;
            $userManualFilesToScan[$relModPath] = file_exists($absModPath) ? (string) file_get_contents($absModPath) : '';
        }

        // Englische Benutzer-Handbücher (docs/en/USER_MANUAL.md, 4 Rollen-Guides, 16 Modulhandbücher) prüfen (F-075)
        $enUserDocPath = $rootDir . '/docs/en/USER_MANUAL.md';
        $enUserErrors = [];
        if (!file_exists($enUserDocPath) || (filesize($enUserDocPath) ?: 0) < 5000) {
            $enUserErrors[] = 'docs/en/USER_MANUAL.md fehlt oder ist < 5.000 Bytes';
        } else {
            $enUserDocContent = (string) file_get_contents($enUserDocPath);
            $userManualFilesToScan['docs/en/USER_MANUAL.md'] = $enUserDocContent;
            foreach ($coreControllers as $ctrlFile) {
                $ctrlName = basename($ctrlFile, '.php');
                if (strpos($enUserDocContent, $ctrlName) === false) {
                    $enUserErrors[] = "Controller '$ctrlName' fehlt in docs/en/USER_MANUAL.md";
                }
            }
            $allEnSubContent = '';
            foreach (array_keys($requiredSubManuals) as $relSubPath) {
                $enRelSub = 'docs/en/' . substr($relSubPath, strlen('docs/'));
                $absEnSub = $rootDir . '/' . $enRelSub;
                if (!file_exists($absEnSub) || (filesize($absEnSub) ?: 0) < 2000) {
                    $enUserErrors[] = $enRelSub . ' (fehlt oder < 2.000 Bytes)';
                } else {
                    $enSubText = (string) file_get_contents($absEnSub);
                    $allEnSubContent .= "\n" . $enSubText;
                    $userManualFilesToScan[$enRelSub] = $enSubText;
                }
            }
            foreach ($coreControllers as $ctrlFile) {
                $ctrlName = basename($ctrlFile, '.php');
                if (strpos($allEnSubContent, $ctrlName) === false) {
                    $enUserErrors[] = "Controller '$ctrlName' fehlt in docs/en/user_manual/*.md";
                }
            }
            $allEnUserModContent = '';
            foreach ($expectedModuleBasenames as $modBase) {
                $relEnModPath = 'docs/en/modules/user/' . $modBase;
                $absEnModPath = $rootDir . '/' . $relEnModPath;
                if (!file_exists($absEnModPath) || (filesize($absEnModPath) ?: 0) < 1500) {
                    $enUserErrors[] = $relEnModPath . ' (fehlt oder < 1.500 Bytes)';
                } else {
                    $enModText = (string) file_get_contents($absEnModPath);
                    $allEnUserModContent .= "\n" . $enModText;
                    $userManualFilesToScan[$relEnModPath] = $enModText;
                }
                if (strpos($enUserDocContent, 'modules/user/' . $modBase) === false) {
                    $enUserErrors[] = $relEnModPath . ' (nicht in docs/en/USER_MANUAL.md verlinkt)';
                }
            }
            foreach ($coreControllers as $ctrlFile) {
                $ctrlName = basename($ctrlFile, '.php');
                if (strpos($allEnUserModContent, $ctrlName) === false) {
                    $enUserErrors[] = "Controller '$ctrlName' fehlt in docs/en/modules/user/*.md";
                }
            }
        }

        foreach ($userManualFilesToScan as $relPath => $content) {
            if (preg_match_all($internalRefPattern, $content, $refMatches)) {
                $samples = array_slice(array_values(array_unique($refMatches[0])), 0, 5);
                $userManualInternalRefs[] = $relPath . ' (' . implode(', ', $samples) . ')';
            }
        }

        if (!empty($missingCoreControllers)) {
            $errors[] = "Fehlende Dokumentation in docs/USER_MANUAL.md für folgende Fach-Controller:\n  - " . implode("\n  - ", $missingCoreControllers);
        } elseif (!empty($missingSubManuals)) {
            $errors[] = "Fehlende oder unvollständige modulare Benutzer-Handbücher in docs/user_manual/:\n  - " . implode("\n  - ", $missingSubManuals);
        } elseif (!empty($missingInSubManuals)) {
            $errors[] = "Fehlende Dokumentation in den modularen Rollen-Handbüchern (docs/user_manual/*.md) für folgende Fach-Controller:\n  - " . implode("\n  - ", $missingInSubManuals);
        } elseif (!empty($missingUserModManuals)) {
            $errors[] = "Fehlende oder unvollständige Benutzer-Modulhandbücher (docs/modules/user/):\n  - " . implode("\n  - ", $missingUserModManuals);
        } elseif (!empty($missingCtrlInUserModManuals)) {
            $errors[] = "Fehlende Dokumentation in den Benutzer-Modulhandbüchern (docs/modules/user/*.md) für folgende Fach-Controller:\n  - " . implode("\n  - ", $missingCtrlInUserModManuals);
        } elseif (!empty($enUserErrors)) {
            $errors[] = "Fehlende oder unvollständige englische Benutzer-Handbücher (docs/en/):\n  - " . implode("\n  - ", array_slice($enUserErrors, 0, 25));
        } elseif (!empty($userManualInternalRefs)) {
            $errors[] = "Interne Entwicklungs-Referenzen (F-0XX, ADR-0XX, features/XXX-...) in Benutzer-Handbüchern (DE/EN) gefunden (für Leser verwirrend; bitte entfernen):\n  - " . implode("\n  - ", $userManualInternalRefs);
        } else {
            echo "[OK] Benutzer-Handbuch DE & EN vorhanden (" . number_format(strlen($userDocContent), 0, ',', '.') . " Bytes DE), 8 Rollen- & 32 Benutzer-Modulhandbücher (DE/EN) verifiziert, frei von internen F-/ADR-IDs und alle " . count($coreControllers ?: []) . " Fach-Controller sind vollständig dokumentiert." . PHP_EOL;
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
    $diffLines = $treeGenerator->getDiffSummary();
    $diffHint = $diffLines !== [] ? "\n  - " . implode("\n  - ", $diffLines) : '';
    $errors[] = "docs/FolderTree.md ist nicht aktuell! Bitte führen Sie 'php bin/generate_folder_tree.php' aus." . $diffHint;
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

        $enPermDocPath = $rootDir . '/docs/en/PERMISSIONS.md';
        $enPermErrors = [];
        if (!file_exists($enPermDocPath) || (filesize($enPermDocPath) ?: 0) < 5000) {
            $enPermErrors[] = 'docs/en/PERMISSIONS.md fehlt oder ist < 5.000 Bytes';
        } else {
            $enPermDocContent = (string) file_get_contents($enPermDocPath);
            foreach (array_keys($definedPermissions) as $permSlug) {
                if (!str_contains($enPermDocContent, $permSlug)) {
                    $enPermErrors[] = "Berechtigung '$permSlug' fehlt in docs/en/PERMISSIONS.md";
                }
            }
        }

        if (!empty($missingPerms)) {
            $errors[] = "Fehlende Dokumentation in docs/PERMISSIONS.md für folgende Berechtigungs-Slugs:\n  - " . implode("\n  - ", $missingPerms);
        } elseif (!empty($enPermErrors)) {
            $errors[] = "Fehlende oder unvollständige englische Berechtigungs-Referenz (docs/en/PERMISSIONS.md):\n  - " . implode("\n  - ", array_slice($enPermErrors, 0, 25));
        } else {
            echo "[OK] Berechtigungs-Referenz DE & EN vorhanden (" . number_format(strlen($permDocContent), 0, ',', '.') . " Bytes DE) und alle " . count($definedPermissions) . " RBAC-Berechtigungen sind dokumentiert." . PHP_EOL;
            $checksPassed++;
        }
    }
}

// 11. Prüfe Einhaltung der GUI- & View-Richtlinien (docs/gui_guidelines.md) über alle Views
$iconHelperContent = (string) file_get_contents($rootDir . '/app/Core/IconHelper.php');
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
    'views/procurement/export_dossier.php',
]);

$viewIter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootDir . '/views', FilesystemIterator::SKIP_DOTS)
);
$viewFiles = [];
foreach ($viewIter as $fileInfo) {
    if ($fileInfo instanceof SplFileInfo && $fileInfo->getExtension() === 'php') {
        $viewFiles[] = $fileInfo->getPathname();
    }
}
sort($viewFiles);

$guiViolations = [];
foreach ($viewFiles as $viewPath) {
    $relView = str_replace('\\', '/', substr($viewPath, strlen($rootDir) + 1));
    $viewContent = (string) file_get_contents($viewPath);

    if (preg_match_all('/<script\b[^>]*>/i', $viewContent, $scriptMatches)) {
        foreach ($scriptMatches[0] as $tag) {
            if (($relView === 'views/layouts/app.php' || $relView === 'views/layouts/guest.php') && stripos($tag, 'src=') !== false) {
                continue;
            }
            $guiViolations[] = "$relView: Unerlaubtes <script>-Tag gefunden (§ 7.3)";
        }
    }

    if ($relView !== 'views/procurement/export_dossier.php' && stripos($viewContent, '<style') !== false) {
        $guiViolations[] = "$relView: Unerlaubtes <style>-Tag gefunden (§ 2)";
    }

    if (!isset($standaloneH1Allowed[$relView]) && stripos($viewContent, '<h1') !== false) {
        $guiViolations[] = "$relView: Doppeltes <h1>-Tag in App-Layout-View gefunden (§ 3.2)";
    }

    if (preg_match('/[\s\/]on[a-z]{2,}\s*=/i', $viewContent, $mEv)) {
        $guiViolations[] = "$relView: Inline-Event-Handler '" . trim($mEv[0]) . "' gefunden (§ 7.3)";
    }

    if ($relView !== 'views/procurement/export_dossier.php' && $relView !== 'views/layouts/app.php') {
        if (preg_match_all('/(?<!&)#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\b/', $viewContent, $hexMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($hexMatches[0] as [$hexVal, $offset]) {
                $prefix = substr($viewContent, max(0, $offset - 8), 8);
                if (stripos($prefix, 'href=') === false && stripos($prefix, 'target=') === false) {
                    $guiViolations[] = "$relView: Direkter Hex-Farbwert '$hexVal' gefunden (§ 2.1)";
                    break;
                }
            }
        }
    }

    if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2190}-\x{21FF}]/u', $viewContent)) {
        $guiViolations[] = "$relView: Emoji oder Unicode-Pfeil/Symbol gefunden (§ 5.7)";
    }

    if (preg_match_all("/svg_icon\(\s*'([^']+)'/", $viewContent, $iconCalls)) {
        foreach ($iconCalls[1] as $iconName) {
            if (!isset($registeredIcons[$iconName])) {
                $guiViolations[] = "$relView: Unbekanntes svg_icon('$iconName') – nicht in IconHelper registriert (§ 5.7)";
            }
        }
    }

    if (preg_match('/class=["\']badge["\']|\bbadge-secondary\b|\bbtn-(?:warning|info|success)\b/', $viewContent, $mBadge)) {
        $guiViolations[] = "$relView: Nicht-standardisierte Badge-/Button-Klasse '{$mBadge[0]}' gefunden (§ 5.3 / § 5.5)";
    }

    if (preg_match('/\b(adm-cr-header|adm-macro-header|adm-int-toolbar|adm-scim-toolbar|adm-mail-page-header|adm-mail-hub-header|adm-cr-filter-bar|adm-cat-filter-bar|adm-mail-filter-form|adm-macro-filter-form|data-filter-bar|irm-page-toolbar|content-header)\b/', $viewContent, $mLayout)) {
        $guiViolations[] = "$relView: Veraltete modul-spezifische Toolbar-/Filter-Klasse '{$mLayout[1]}' gefunden – bitte .page-toolbar / .filter-card / .filter-bar verwenden (§ 4.6 / § 5.3.1, F-069)";
    }

    if (preg_match('/\bdata-auto-submit\s*=/', $viewContent)) {
        $guiViolations[] = "$relView: Veraltetes Attribut 'data-auto-submit' gefunden – bitte einheitlich 'data-submit-on-change=\"true\"' verwenden (§ 5.3.1, F-069)";
    }

    if (preg_match('/\b(?:alert|confirm|prompt)\s*\(/', $viewContent, $mDlg)) {
        $guiViolations[] = "$relView: Nativer Browser-Dialog '{$mDlg[0]}' gefunden (§ 5.9)";
    }

    if ($relView !== 'views/partials/flash_messages.php') {
        if (preg_match('/class=["\'][^"\']*\b(?:flash-stack|sa-toast-container|sa-toast)\b/', $viewContent, $mToast)) {
            $guiViolations[] = "$relView: Eigener Flash-/Toast-Container '{$mToast[0]}' außerhalb von views/partials/flash_messages.php gefunden – bitte ausschließlich Session::flash() / ServiceAnker.toast verwenden (§ 5.9.2, F-111)";
        }
        if (preg_match("/Session::getFlash\(\s*['\"](?:success|error|danger|warning|info)['\"]/", $viewContent, $mFlash)) {
            $guiViolations[] = "$relView: Manuelles Session::getFlash() für Standard-Meldungen gefunden – bitte ausschließlich das zentrale Toast-System (views/partials/flash_messages.php) verwenden (§ 5.9.2, F-111)";
        }
    }

    if (preg_match('/Session::setFlash\s*\(/', $viewContent)) {
        $guiViolations[] = "$relView: Ungültiger Aufruf Session::setFlash() gefunden – bitte Session::flash() verwenden (§ 5.9.2, F-111)";
    }

    if (preg_match('/\b(Ihnen|Ihre|Ihrer|Ihren|Ihrem)\b/u', $viewContent, $mSie)) {
        $guiViolations[] = "$relView: Formelle Anrede '{$mSie[1]}' statt informellem 'Du' gefunden (§ 6)";
    }

    foreach (explode("\n", $viewContent) as $lineText) {
        $trimmedLine = ltrim($lineText);
        if (str_starts_with($trimmedLine, '//') || str_starts_with($trimmedLine, '*') || str_starts_with($trimmedLine, '/*')) {
            continue;
        }
        if (preg_match('/(Repository|Service::|TicketStateMachine::|new\s+[A-Za-z0-9_\\\\]*Service)/', $trimmedLine, $mSvc)) {
            $guiViolations[] = "$relView: Direkter Service-/Repository-Aufruf '{$mSvc[1]}' in View gefunden (§ 7.1)";
            break;
        }
    }
}

// 11b. Verbindliches Toast-System über Controller/App & Frontend-JS-Module prüfen (F-111)
$appToastIter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootDir . '/app', FilesystemIterator::SKIP_DOTS)
);
foreach ($appToastIter as $appFile) {
    if (!$appFile instanceof SplFileInfo || $appFile->getExtension() !== 'php') {
        continue;
    }
    $relApp = str_replace('\\', '/', substr($appFile->getPathname(), strlen($rootDir) + 1));
    $appContent = (string) file_get_contents($appFile->getPathname());
    if (preg_match('/Session::setFlash\s*\(/', $appContent)) {
        $guiViolations[] = "$relApp: Ungültiger Aufruf Session::setFlash() gefunden – bitte Session::flash() verwenden (§ 5.9.2, F-111)";
    }
    if ($relApp !== 'app/Core/Session.php' && preg_match("/Session::getFlash\(\s*['\"](?:success|error|danger|warning|info)['\"]/", $appContent)) {
        $guiViolations[] = "$relApp: Manuelles Session::getFlash() für Standard-Meldungen umgeht das einheitliche Toast-System (§ 5.9.2, F-111)";
    }
}

$jsToastIter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootDir . '/public/assets/js', FilesystemIterator::SKIP_DOTS)
);
foreach ($jsToastIter as $jsFile) {
    if (!$jsFile instanceof SplFileInfo || $jsFile->getExtension() !== 'js') {
        continue;
    }
    $relJs = str_replace('\\', '/', substr($jsFile->getPathname(), strlen($rootDir) + 1));
    if ($relJs === 'public/assets/js/modules/modal.js') {
        continue;
    }
    $jsContent = (string) file_get_contents($jsFile->getPathname());
    if (preg_match('/\bsa-toast-container\b|className\s*=\s*[\'"`][^\'"`]*\bsa-toast\b/', $jsContent)) {
        $guiViolations[] = "$relJs: Manuelle .sa-toast-DOM-Erzeugung außerhalb von modal.js gefunden – bitte ServiceAnker.toast / toast() verwenden (§ 5.9.2, F-111)";
    }
}

if (!empty($guiViolations)) {
    $errors[] = "Verstöße gegen docs/gui_guidelines.md in PHP-Views festgestellt:\n  - " . implode("\n  - ", array_slice($guiViolations, 0, 25));
} else {
    echo "[OK] GUI- & View-Richtlinien (docs/gui_guidelines.md) über alle " . count($viewFiles) . " PHP-Views verifiziert (0 Verstöße)." . PHP_EOL;
    $checksPassed++;
}

// 12. Prüfe zentrale Security- & Code-Hardening-Invarianten
$securityViolations = [];

// 12a. CLI-SAPI-Guards in allen Skripten unter cli/ und bin/
foreach (['cli', 'bin'] as $cliSubdir) {
    $cliFiles = glob($rootDir . '/' . $cliSubdir . '/*.php') ?: [];
    sort($cliFiles);
    foreach ($cliFiles as $cliPath) {
        $relCli = str_replace('\\', '/', substr($cliPath, strlen($rootDir) + 1));
        $cliContent = (string) file_get_contents($cliPath);
        $delegatesToGuarded = (bool) preg_match(
            "/require(?:_once)?\s+[^;]*(?:bootstrap_cli\.php|database\/seeds\/seed\.php|cli\/migrate\.php|cli\/generate_db_grants\.php)/",
            $cliContent
        );
        $hasCliGuard = str_contains($cliContent, 'CliGuard::assertCli()')
            || str_contains($cliContent, "PHP_SAPI !== 'cli'");
        if (!$delegatesToGuarded && !$hasCliGuard) {
            $securityViolations[] = "$relCli: Fehlender CLI-SAPI-Guard (CliGuard::assertCli())";
        }
        if (str_contains($cliContent, "PHP_SAPI !== 'cli' && isset(\$_SERVER['REMOTE_ADDR'])")) {
            $securityViolations[] = "$relCli: Veralteter, auf REMOTE_ADDR abgeschwächter CLI-Guard";
        }
    }
}

// 12b. Fail-Closed Auth/Crypto/Upload/Abort-Invarianten & TLS-Verifikation unter app/
$appIter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootDir . '/app', FilesystemIterator::SKIP_DOTS)
);
foreach ($appIter as $appFile) {
    if (!$appFile instanceof SplFileInfo || $appFile->getExtension() !== 'php') {
        continue;
    }
    $relApp = str_replace('\\', '/', substr($appFile->getPathname(), strlen($rootDir) + 1));
    $appContent = (string) file_get_contents($appFile->getPathname());
    if (preg_match("/Session::get\(\s*['\"]user_id['\"]\s*,\s*1\s*\)|Session::get\(\s*['\"]user_id['\"][^)]*\)\s*(?:\?:|\?\?)\s*1\b/", $appContent)) {
        $securityViolations[] = "$relApp: Fail-open Fallback auf user_id = 1 gefunden";
    }
    if (preg_match('/CURLOPT_SSL_VERIFYPEER\s*=>\s*(?:false|0)|CURLOPT_SSL_VERIFYHOST\s*=>\s*(?:false|0)\b/i', $appContent)) {
        $securityViolations[] = "$relApp: Deaktivierte cURL TLS-Verifikation (VERIFYPEER/VERIFYHOST) gefunden";
    }
    if (preg_match('/Crypto::decrypt\([^;]+\)\s*\?\?\s*\$/', $appContent)) {
        $securityViolations[] = "$relApp: Fail-open Crypto::decrypt()-Fallback auf Chiffretext-Variable gefunden";
    }
    if (preg_match('/Response::abort\(\s*[45]\d{2}\b/', $appContent)) {
        $securityViolations[] = "$relApp: Fehlerhafter Response::abort()-Aufruf ohne \$request als ersten Parameter gefunden";
    }
    if (str_starts_with($relApp, 'app/Controllers/') && preg_match('/\$_FILES\s*\[/', $appContent)) {
        $securityViolations[] = "$relApp: Direkter \$_FILES-Zugriff im Controller gefunden (stets \$request->file() nutzen)";
    }
}

// 12c. Strikte CSP ohne 'unsafe-inline' in script-src sowie Apache Header setifempty (Schutz von CSP: sandbox)
foreach ([
    'app/Core/Response.php',
    'docker/apache-security.conf',
    'public/.htaccess',
    'public/web.config',
    'app/Services/BareMetalSetupService.php',
] as $cspRel) {
    $cspContent = (string) file_get_contents($rootDir . '/' . $cspRel);
    if (preg_match("/script-src[^;\n]*unsafe-inline/", $cspContent)) {
        $securityViolations[] = "$cspRel: Unerlaubtes 'unsafe-inline' in script-src Direktive";
    }
    if (in_array($cspRel, ['docker/apache-security.conf', 'public/.htaccess', 'app/Services/BareMetalSetupService.php'], true)
        && preg_match('/Header\s+always\s+set\s+Content-Security-Policy\b/i', $cspContent)) {
        $securityViolations[] = "$cspRel: Apache nutzt 'Header always set Content-Security-Policy' statt 'Header setifempty' (überschreibt/dupliziert PHP CSP: sandbox)";
    }
}

// 12d. Keine MySQL-Klartext-Passwort-Flags (-p$...) in Deployment-/Compose-Dateien
foreach ([
    'deploy.sh',
    'docker-compose.yml',
    'docker-compose.prod.yml',
    'docker-compose.snap.yml',
    'Dockerfile',
] as $infraRel) {
    $infraPath = $rootDir . '/' . $infraRel;
    if (!is_file($infraPath)) {
        continue;
    }
    $infraContent = (string) file_get_contents($infraPath);
    if (preg_match('/mysql(?:admin)?\b[^\n]*\s-p[\"\']?\$/i', $infraContent)) {
        $securityViolations[] = "$infraRel: MySQL-Klartext-Passwort per CLI-Flag (-p\$...) gefunden (stets MYSQL_PWD verwenden)";
    }
}

if (!empty($securityViolations)) {
    $errors[] = "Verstöße gegen Security- & Code-Hardening-Invarianten:\n  - " . implode("\n  - ", array_slice($securityViolations, 0, 25));
} else {
    echo "[OK] Security- & Code-Hardening-Invarianten (CLI-Guards, Fail-Closed-Session, TLS, Strikte CSP) verifiziert (0 Verstöße)." . PHP_EOL;
    $checksPassed++;
}

// 13. Prüfe Internationalisierung & Sprachpakete (lang/{locale}/, F-074)
require_once $rootDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($rootDir);
\App\Core\LocaleRegistry::setBaseDir($rootDir . '/lang');

$i18nViolations = [];
$installedLocales = \App\Core\LocaleRegistry::all();
if (!isset($installedLocales['de'])) {
    $i18nViolations[] = "Referenz-Sprachpaket 'lang/de/manifest.php' wurde nicht gefunden oder ist ungültig.";
} else {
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

    $refDomains = \App\Core\LocaleRegistry::listDomains('de');
    $refFlat = [];
    foreach ($refDomains as $domain) {
        $flat = \App\Core\Translator::flattenCatalog(\App\Core\LocaleRegistry::loadDomain('de', $domain));
        foreach ($flat as $k => $v) {
            $fullKey = $domain . '.' . $k;
            $refFlat[$fullKey] = $v;
            if (trim($v) === '') {
                $i18nViolations[] = "lang/de/{$domain}.php: Leerer Übersetzungswert für '{$fullKey}'";
            }
            if (preg_match('/\b(Ihnen|Ihre|Ihrer|Ihren|Ihrem)\b/u', $v, $mSie)) {
                $i18nViolations[] = "lang/de/{$domain}.php: Formelle Anrede '{$mSie[1]}' statt informellem 'Du' in '{$fullKey}'";
            }
            if (preg_match('/\{[a-zA-Z0-9_]+\s*,\s*(?:plural|select|selectordinal)\b/', $v) === 1 && class_exists(\MessageFormatter::class)) {
                if (\MessageFormatter::create('de_DE', $v) === null) {
                    $i18nViolations[] = "lang/de/{$domain}.php: Ungültige ICU-Syntax in '{$fullKey}'";
                }
            }
        }
    }

    $strictCheckedLocales = ['de'];
    foreach ($installedLocales as $locCode => $manifest) {
        if ($locCode === 'de') {
            continue;
        }
        $locDomains = \App\Core\LocaleRegistry::listDomains($locCode);
        $locFlat = [];
        foreach ($locDomains as $domain) {
            $flat = \App\Core\Translator::flattenCatalog(\App\Core\LocaleRegistry::loadDomain($locCode, $domain));
            foreach ($flat as $k => $v) {
                $fullKey = $domain . '.' . $k;
                $locFlat[$fullKey] = $v;
                if (preg_match('/\{[a-zA-Z0-9_]+\s*,\s*(?:plural|select|selectordinal)\b/', $v) === 1 && class_exists(\MessageFormatter::class)) {
                    if (\MessageFormatter::create($manifest->intlLocale, $v) === null) {
                        $i18nViolations[] = "lang/{$locCode}/{$domain}.php: Ungültige ICU-Syntax in '{$fullKey}'";
                    }
                }
            }
        }

        if ($manifest->strict) {
            $strictCheckedLocales[] = $locCode;
            foreach ($refFlat as $fullKey => $refVal) {
                if (!array_key_exists($fullKey, $locFlat)) {
                    $i18nViolations[] = "lang/{$locCode}: Fehlender Übersetzungsschlüssel '{$fullKey}'";
                    continue;
                }
                $locVal = $locFlat[$fullKey];
                if (trim($locVal) === '') {
                    $i18nViolations[] = "lang/{$locCode}: Leerer Übersetzungswert für '{$fullKey}'";
                    continue;
                }
                if ($extractPlaceholders($refVal) !== $extractPlaceholders($locVal)) {
                    $i18nViolations[] = "lang/{$locCode}: Abweichende Platzhalter in '{$fullKey}'";
                }
            }
            foreach (array_keys($locFlat) as $extraKey) {
                if (!array_key_exists($extraKey, $refFlat)) {
                    $i18nViolations[] = "lang/{$locCode}: Verwaister Übersetzungsschlüssel '{$extraKey}' (nicht in lang/de vorhanden)";
                }
            }
        }
    }

    // 13b. Prüfe Vollständigkeit der englischen Kerndokumentation (docs/en/, F-075)
    $expectedEnDocs = \App\Services\DocumentationLocaleService::getExpectedTranslatedPaths()['all'];
    foreach ($expectedEnDocs as $canonicalRel) {
        $absEnDoc = $rootDir . '/docs/en/' . $canonicalRel;
        $minBytes = match (true) {
            $canonicalRel === 'TECHNICAL_DOCUMENTATION.md' => 10000,
            in_array($canonicalRel, ['USER_MANUAL.md', 'ADMIN_MANUAL.md', 'PERMISSIONS.md', 'hardening.md'], true) => 5000,
            str_starts_with($canonicalRel, 'user_manual/') => 2000,
            default => 1500,
        };
        if (!is_file($absEnDoc) || (filesize($absEnDoc) ?: 0) < $minBytes) {
            $i18nViolations[] = "docs/en/{$canonicalRel}: Fehlt oder unterschreitet Mindestgröße (< {$minBytes} Bytes)";
        }
    }

    if (!empty($i18nViolations)) {
        $errors[] = "Verstöße gegen i18n-Sprachpaket- & Dokumentations-Integrität (F-074/F-075):\n  - " . implode("\n  - ", array_slice($i18nViolations, 0, 25));
    } else {
        echo "[OK] i18n-Sprachpakete (" . implode(', ', $strictCheckedLocales) . ") mit " . count($refFlat) . " Schlüsseln sowie " . count($expectedEnDocs) . " englische Dokumentationsdateien (docs/en/) verifiziert (100 % Parität, ICU & Du-Tonalität OK)." . PHP_EOL;
        $checksPassed++;
    }
}

// 14. Prüfe zentrale Projektversion (VERSION <-> CHANGELOG.md) sowie einheitlichen 4-Zeilen-Kopfbereich aller verwalteten Dokumente (DE & EN)
{
    require_once $rootDir . '/app/Core/Autoloader.php';
    \App\Core\Autoloader::register($rootDir);

    $headerViolations = [];
    $versionFile = \App\Core\AppVersion::versionFilePath($rootDir);
    $projectVersion = \App\Core\AppVersion::readFromFile($versionFile);

    if ($projectVersion === null) {
        $headerViolations[] = "VERSION fehlt oder enthält keine gültige SemVer-Version (erwartet X.Y.Z)";
    } else {
        $changelogPath = $rootDir . '/CHANGELOG.md';
        if (!is_file($changelogPath)) {
            $headerViolations[] = "CHANGELOG.md fehlt – Versionsabgleich mit VERSION ({$projectVersion}) nicht möglich";
        } else {
            $changelogContent = (string) file_get_contents($changelogPath);
            if (!\App\Core\DocumentationHeaderValidator::hasUnreleasedChangelogSection($changelogContent)) {
                $headerViolations[] = "CHANGELOG.md fehlt der Abschnitt `## [Unreleased]` für laufende Änderungen (Keep a Changelog)";
            }
            $changelogVersion = \App\Core\DocumentationHeaderValidator::extractLatestChangelogVersion($changelogContent);
            if ($changelogVersion === null) {
                $headerViolations[] = "CHANGELOG.md enthält keine gültige Release-Überschrift `## [X.Y.Z]`";
            } elseif ($changelogVersion !== $projectVersion) {
                $headerViolations[] = "VERSION ({$projectVersion}) stimmt nicht mit dem obersten Release in CHANGELOG.md ({$changelogVersion}) überein";
            }
        }

        $managedDocs = \App\Core\DocumentationHeaderValidator::managedDocuments();
        foreach ($managedDocs as $docSpec) {
            foreach (\App\Core\DocumentationHeaderValidator::validateDocument($rootDir, $docSpec['relativePath'], $docSpec['locale'], $projectVersion) as $violation) {
                $headerViolations[] = $violation;
            }
        }
    }

    if (!empty($headerViolations)) {
        $errors[] = "Verstöße gegen zentrale Projektversionierung & einheitlichen Dokumentations-Kopfbereich (VERSION / 4-Zeilen-Schema):\n  - "
            . implode("\n  - ", array_slice($headerViolations, 0, 25))
            . (count($headerViolations) > 25 ? "\n  ... (+" . (count($headerViolations) - 25) . " weitere)" : '');
    } else {
        $managedCount = count(\App\Core\DocumentationHeaderValidator::managedDocuments());
        echo "[OK] Projektversion ({$projectVersion}, synchron zu CHANGELOG.md) & einheitlicher 4-Zeilen-Kopfbereich inkl. Querverweisen für alle {$managedCount} verwalteten DE/EN-Dokumente verifiziert." . PHP_EOL;
        $checksPassed++;
    }
}

// 15. Prüfe vollständige Link-, Anker- & Navigations-Integrität des zweisprachigen MkDocs-Portals (DE & EN)
{
    $prepareDocsScript = $rootDir . '/website/prepare_docs.py';
    if (!is_file($prepareDocsScript)) {
        $errors[] = "website/prepare_docs.py wurde nicht gefunden – MkDocs-Link- & Anker-Prüfung nicht möglich.";
    } elseif (!function_exists('proc_open')) {
        $errors[] = "PHP-Funktion proc_open() ist deaktiviert – MkDocs-Link- & Anker-Prüfung (website/prepare_docs.py --check) konnte nicht ausgeführt werden.";
    } else {
        $runProcess = static function (array $cmd, string $cwd): array {
            $stdoutTmp = tmpfile();
            $stderrTmp = tmpfile();
            if ($stdoutTmp === false || $stderrTmp === false) {
                return [-1, '', 'Temporäre Ausgabe-Streams für Subprozess konnten nicht erstellt werden.'];
            }
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => $stdoutTmp,
                2 => $stderrTmp,
            ];
            $proc = @proc_open($cmd, $descriptors, $pipes, $cwd);
            if (!is_resource($proc)) {
                fclose($stdoutTmp);
                fclose($stderrTmp);
                return [-1, '', 'Subprozess konnte nicht gestartet werden.'];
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
            [$verExit, $verOut, $verErr] = $runProcess(array_merge($candidate, ['--version']), $rootDir);
            if ($verExit === 0 && str_starts_with(trim($verOut !== '' ? $verOut : $verErr), 'Python 3.')) {
                $pythonCmd = $candidate;
                break;
            }
        }

        if ($pythonCmd === null) {
            $errors[] = "Python 3 wurde nicht gefunden – für die MkDocs-Link- & Anker-Prüfung (website/prepare_docs.py --check) ist Python 3 erforderlich.";
        } else {
            [$prepExit, $prepOut, $prepErr] = $runProcess(
                array_merge($pythonCmd, [$prepareDocsScript, '--check']),
                $rootDir
            );
            if ($prepExit !== 0) {
                $rawDetail = trim($prepErr !== '' ? $prepErr : $prepOut);
                $detailLines = array_values(array_filter(
                    array_map('trim', preg_split('/\r?\n/', $rawDetail) ?: []),
                    static fn (string $l): bool => $l !== ''
                ));
                $errors[] = "MkDocs-Portal-Link- & Anker-Verifikation (website/prepare_docs.py --check) fehlgeschlagen:\n  "
                    . implode("\n  ", array_slice($detailLines, 0, 30))
                    . (count($detailLines) > 30 ? "\n  ... (+" . (count($detailLines) - 30) . " weitere)" : '');
            } else {
                $totalPages = 0;
                $totalLinks = 0;
                if (preg_match_all('/\((\d+)\s+Seiten,\s+(\d+)\s+geprüfte Links,\s+0 Fehler\)/u', $prepOut, $stats, PREG_SET_ORDER)) {
                    foreach ($stats as $row) {
                        $totalPages += (int) $row[1];
                        $totalLinks += (int) $row[2];
                    }
                }
                $statsText = $totalPages > 0
                    ? " ({$totalPages} Seiten, {$totalLinks} Links & Anker, 0 Fehler)"
                    : " (0 Fehler)";
                echo "[OK] Zweisprachiges MkDocs-Portal (DE & EN, website/prepare_docs.py --check){$statsText} verifiziert." . PHP_EOL;
                $checksPassed++;
            }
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
