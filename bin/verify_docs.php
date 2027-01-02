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
 * 16. Import-/Export-Abdeckung & Fachbereichs-Schema-Synchronisation (App\Core\ImportExportSchemaSyncValidator: SQL-Spalten, Enums, SystemModule, Paket-Topologie & Secret-Schutz)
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
    $errors[] = "docs/FolderTree.md wurde nicht gefunden! Bitte führe 'php bin/generate_folder_tree.php' aus.";
} elseif (!$treeGenerator->isUpToDate()) {
    $diffLines = $treeGenerator->getDiffSummary();
    $diffHint = $diffLines !== [] ? "\n  - " . implode("\n  - ", $diffLines) : '';
    $errors[] = "docs/FolderTree.md ist nicht aktuell! Bitte führe 'php bin/generate_folder_tree.php' aus." . $diffHint;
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
]);

// Legacy-Ratchets (Zero-New-Violations): Bestehende Inline-Style-Altlasten sind gedeckelt; neue Verstöße schlagen sofort fehl (DOC-07, GUI-07)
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

// Explizite Ausnahmenliste für den 2-Stufen-Tabellenstandard (§ 5.4, F-129): Nicht-Listen-, Matrix-, Formular- & Mini-Tabellen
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

// Strukturelle Sonderfälle (exklusiver Tab-Branch mit gemeinsamer Paginierungsleiste bzw. verschachtelte Inline-Diff-Tabelle in <td>)
$tableStructuralDeltas = [
    'views/admin/mail/index.php' => 1,
    'views/cmdb/baseline_diff.php' => 1,
];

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

// 11a. Verbindliches ServiceAnker-Utility-System (GUI-08):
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

$cssFiles = glob($rootDir . '/public/assets/css/*.css') ?: [];
sort($cssFiles);
$definedCssClasses = [];
$definedCssVars = [];
$cleanCssByFile = [];
foreach ($cssFiles as $cssPath) {
    $relCss = str_replace('\\', '/', substr($cssPath, strlen($rootDir) + 1));
    $cleanCss = (string) preg_replace('/\/\*.*?\*\//s', '', (string) file_get_contents($cssPath));
    $cleanCss = (string) preg_replace('/url\([^)]*\)|"[^"]*"|\'[^\']*\'/', '', $cleanCss);
    $cleanCssByFile[$relCss] = $cleanCss;
    if (preg_match($bootstrapCssSelectorPattern, $cleanCss, $mCssBs)) {
        $guiViolations[] = "$relCss: Verbotener Bootstrap-Utility-/Alt-Selektor '.{$mCssBs[1]}' gefunden (§ 4.3, GUI-08)";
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
}
foreach ($cleanCssByFile as $relCss => $cleanCss) {
    if (preg_match_all('/var\(\s*(--[a-zA-Z0-9_-]+)\s*\)/', $cleanCss, $mVarUse)) {
        foreach (array_unique($mVarUse[1]) as $usedVar) {
            if (!isset($definedCssVars[$usedVar])) {
                $guiViolations[] = "$relCss: Undefinierte CSS-Variable '$usedVar' ohne Fallback gefunden (§ 2.1, GUI-02)";
            }
        }
    }
}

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

    if (stripos($viewContent, '<style') !== false) {
        $guiViolations[] = "$relView: Unerlaubtes <style>-Tag gefunden (§ 2)";
    }

    if (!isset($standaloneH1Allowed[$relView]) && stripos($viewContent, '<h1') !== false) {
        $guiViolations[] = "$relView: Doppeltes <h1>-Tag in App-Layout-View gefunden (§ 3.2)";
    }

    if (preg_match('/[\s\/]on[a-z]{2,}\s*=/i', $viewContent, $mEv)) {
        $guiViolations[] = "$relView: Inline-Event-Handler '" . trim($mEv[0]) . "' gefunden (§ 7.3)";
    }

    if ($relView !== 'views/layouts/app.php') {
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

    if (preg_match('/\be\s*\(\s*safe_href\s*\(/', $viewContent)) {
        $guiViolations[] = "$relView: Doppeltes Escaping e(safe_href(...)) gefunden – safe_href() escaped bereits HTML-sicher (§ 7.2, GUI-01)";
    }

    if (preg_match('/\bproc-toolbar(?:-actions)?\b/', $viewContent, $mProcTb)) {
        $guiViolations[] = "$relView: Verbotene modul-spezifische Toolbar-Klasse '{$mProcTb[0]}' gefunden – bitte .page-toolbar / .action-group verwenden (§ 4.6, GUI-05)";
    }

    $viewHead = implode("\n", array_slice(explode("\n", $viewContent), 0, 5));
    if (!str_contains($viewHead, 'declare(strict_types=1);')) {
        $guiViolations[] = "$relView: Fehlende declare(strict_types=1);-Deklaration im View-Kopf (ADR § 1, ARCH-12)";
    }

    if (preg_match('/\$_(?:GET|POST|SERVER|COOKIE|SESSION|REQUEST)\b/', $viewContent, $mSuper)) {
        $guiViolations[] = "$relView: Direkter Superglobal-Zugriff '{$mSuper[0]}' in View gefunden – Daten über Controller/View-Adapter übergeben (ADR § 1, ARCH-15)";
    }

    $inlineStyleCount = preg_match_all('/\bstyle\s*=\s*["\']/', $viewContent);
    $inlineStyleCap = $legacyInlineStyleCaps[$relView] ?? 0;
    if ($inlineStyleCount > $inlineStyleCap) {
        $guiViolations[] = "$relView: Neue Inline-style=\"...\"-Attribute gefunden ({$inlineStyleCount} > erlaubtes Altbestand-Limit {$inlineStyleCap}, § 7.3, DOC-07)";
    }

    if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2190}-\x{21FF}]/u', $viewContent)) {
        $guiViolations[] = "$relView: Emoji oder Unicode-Pfeil/Symbol gefunden (§ 5.7)";
    }

    if (preg_match('/&(?:r|l|u|d)arr;/', $viewContent, $mArr)) {
        $guiViolations[] = "$relView: HTML-Pfeil-Entität '{$mArr[0]}' gefunden – bitte svg_icon('arrow-*') verwenden (§ 5.7, GUI-09)";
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

    if (preg_match('/\b(adm-cr-header|adm-macro-header|adm-int-toolbar|adm-scim-toolbar|adm-ldap-toolbar|adm-usr-toolbar|adm-rbac-toolbar|adm-sso-toolbar|adm-mail-page-header|adm-mail-hub-header|adm-cr-filter-bar|adm-cat-filter-bar|adm-mail-filter-form|adm-macro-filter-form|data-filter-bar|irm-page-toolbar|content-header)\b/', $viewContent, $mLayout)) {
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
    $reportedViewBs = [];
    $reportedViewUndef = [];
    foreach ($viewClassChunks as $classChunk) {
        if (preg_match_all($bootstrapTokenPattern, $classChunk, $mViewBs)) {
            foreach ($mViewBs[1] as $bsTok) {
                if (!isset($reportedViewBs[$bsTok])) {
                    $reportedViewBs[$bsTok] = true;
                    $guiViolations[] = "$relView: Verbotene Bootstrap-Utility-Klasse '$bsTok' gefunden – bitte ServiceAnker-Utilities aus § 4.3 verwenden (GUI-08)";
                }
            }
        }
        if (preg_match_all($utilityNamespacePattern, $classChunk, $mViewUtil)) {
            foreach ($mViewUtil[1] as $utilTok) {
                if (!isset($definedCssClasses[$utilTok]) && !isset($reportedViewUndef[$utilTok])) {
                    $reportedViewUndef[$utilTok] = true;
                    $guiViolations[] = "$relView: Undefinierte Utility-Klasse '$utilTok' – kein passender Selektor in public/assets/css/{main,components}.css (§ 4.3, GUI-08)";
                }
            }
        }
    }

    // 11a-2. Verbindlicher 2-Stufen-Tabellenstandard (§ 5.4, F-129):
    // Jede nicht-ausgenommene View mit <table> muss pagination.php (Stufe 1) oder table_footer.php (Stufe 2)
    // samt Vollbild-/Viewport-Container-Marker nutzen und alle Datentabellen abdecken.
    $tableTagCount = preg_match_all('/<table\b/i', $viewContent);
    if ($tableTagCount > 0 && !isset($tableStandardAllowlist[$relView])) {
        $pagIncludeCount = preg_match_all('/partials\/pagination\.php/', $viewContent);
        $footerIncludeCount = preg_match_all('/partials\/table_footer\.php/', $viewContent);
        $totalBars = $pagIncludeCount + $footerIncludeCount;
        $hasTableContainer = str_contains($viewContent, 'data-table-fullscreen-card="true"')
            || str_contains($viewContent, 'table_viewport_attrs(');
        $structuralDelta = $tableStructuralDeltas[$relView] ?? 0;

        if ($totalBars === 0) {
            $guiViolations[] = "$relView: Datentabelle ohne zentrales Partial 'views/partials/pagination.php' (Stufe 1) oder 'views/partials/table_footer.php' (Stufe 2) gefunden (§ 5.4, F-129)";
        } elseif (($totalBars + $structuralDelta) < $tableTagCount) {
            $guiViolations[] = "$relView: Unvollständige Tabellenabdeckung ({$tableTagCount} <table>-Elemente, aber nur {$totalBars} Paginierungs-/Fußleisten-Partials, § 5.4, F-129)";
        }
        if (!$hasTableContainer) {
            $guiViolations[] = "$relView: Fehlender Vollbild-/Viewport-Container-Marker (table_viewport_attrs() oder data-table-fullscreen-card=\"true\", § 5.4, F-129)";
        }
        if ($footerIncludeCount > 0) {
            $tfTotalAssigns = preg_match_all('/\$tableFooterTotal\s*=/', $viewContent);
            $tfKeyAssigns = preg_match_all('/\$tableFooterKey\s*=/', $viewContent);
            if ($tfTotalAssigns < $footerIncludeCount || $tfKeyAssigns < $footerIncludeCount) {
                $guiViolations[] = "$relView: Unvollständige table_footer.php-Variablen (\$tableFooterTotal/\$tableFooterKey für jedes Include erforderlich, § 5.4, F-129)";
            }
        }
        if (preg_match_all('/data-fs-key="([^"]+)"/', $viewContent, $mFsKeys)) {
            $seenFsKeys = [];
            foreach ($mFsKeys[1] as $fsKeyVal) {
                if (str_contains($fsKeyVal, '<?')) {
                    continue;
                }
                if (isset($seenFsKeys[$fsKeyVal])) {
                    $guiViolations[] = "$relView: Doppelter statischer data-fs-key='{$fsKeyVal}' in derselben View (§ 5.4, F-121/F-129)";
                }
                $seenFsKeys[$fsKeyVal] = true;
            }
        }
    }
}

// 11b. Verbindliches Toast-System, Du-Tonalität & Superglobal-Verbot über App & Frontend-JS-Module prüfen (F-111, GUI-04, ARCH-15)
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
    if (str_starts_with($relApp, 'app/Services/')) {
        if (preg_match('/\$_(?:GET|POST|SERVER|COOKIE|SESSION|REQUEST)\b/', $appContent, $mSvcSuper)) {
            $guiViolations[] = "$relApp: Direkter Superglobal-Zugriff '{$mSvcSuper[0]}' in Service gefunden (ADR § 1, ARCH-15)";
        }
        foreach (explode("\n", $appContent) as $svcLine) {
            $trimmedSvc = ltrim($svcLine);
            if (str_starts_with($trimmedSvc, '//') || str_starts_with($trimmedSvc, '*') || str_starts_with($trimmedSvc, '/*')) {
                continue;
            }
            if (preg_match('/[\'\"][^\'\"]*\b(Sie|Ihnen|Ihre|Ihrer|Ihren|Ihrem|Ihr)\b[^\'\"]*[\'\"]/u', $svcLine, $mSvcSie)) {
                $guiViolations[] = "$relApp: Formelle Anrede '{$mSvcSie[1]}' in Service-String gefunden – bitte informelles 'Du' verwenden (§ 6, GUI-04)";
                break;
            }
        }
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
    $jsContent = (string) file_get_contents($jsFile->getPathname());
    if ($relJs !== 'public/assets/js/modules/modal.js' && preg_match('/\bsa-toast-container\b|className\s*=\s*[\'"`][^\'"`]*\bsa-toast\b/', $jsContent)) {
        $guiViolations[] = "$relJs: Manuelle .sa-toast-DOM-Erzeugung außerhalb von modal.js gefunden – bitte ServiceAnker.toast / toast() verwenden (§ 5.9.2, F-111)";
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
                $guiViolations[] = "$relJs:{$lineNo}: location.reload() ohne vorheriges preserveScroll() gefunden – bitte ServiceAnker.preserveScroll() vor Reloads aufrufen (§ 5.9.3, F-111/F-130)";
            }
        }
    }
    if (preg_match('/&(?:r|l|u|d)arr;/', $jsContent, $mJsArr)) {
        $guiViolations[] = "$relJs: HTML-Pfeil-Entität '{$mJsArr[0]}' in JS-Modul gefunden – bitte SVG-Icon verwenden (§ 5.7, GUI-09)";
    }

    if (preg_match_all('/(?:querySelector(?:All)?|closest|matches)\s*\(\s*[\'"`]([^\'"`]+)[\'"`]/', $jsContent, $mJsSel)) {
        foreach ($mJsSel[1] as $selStr) {
            if (preg_match($bootstrapCssSelectorPattern, $selStr, $mJsSelBs)) {
                $guiViolations[] = "$relJs: Verbotener Bootstrap-Utility-Selektor '.{$mJsSelBs[1]}' in DOM-Abfrage gefunden (§ 4.3, GUI-08)";
            }
        }
    }
    if (preg_match('/(?<=[\'"`\s,>+~])\.(' . $bootstrapUtilityCore . ')(?![a-zA-Z0-9_-])/', $jsContent, $mJsDotBs)) {
        $guiViolations[] = "$relJs: Verbotener Bootstrap-Utility-Selektor '.{$mJsDotBs[1]}' gefunden (§ 4.3, GUI-08)";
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
    $reportedJsBs = [];
    $reportedJsUndef = [];
    foreach ($jsClassChunks as $jsChunk) {
        if (preg_match_all($bootstrapTokenPattern, $jsChunk, $mJsBs)) {
            foreach ($mJsBs[1] as $bsTok) {
                if (!isset($reportedJsBs[$bsTok])) {
                    $reportedJsBs[$bsTok] = true;
                    $guiViolations[] = "$relJs: Verbotene Bootstrap-Utility-Klasse '$bsTok' gefunden – bitte ServiceAnker-Utilities aus § 4.3 verwenden (GUI-08)";
                }
            }
        }
        if (preg_match_all($utilityNamespacePattern, $jsChunk, $mJsUtil)) {
            foreach ($mJsUtil[1] as $utilTok) {
                if (!isset($definedCssClasses[$utilTok]) && !isset($reportedJsUndef[$utilTok])) {
                    $reportedJsUndef[$utilTok] = true;
                    $guiViolations[] = "$relJs: Undefinierte Utility-Klasse '$utilTok' – kein passender Selektor in public/assets/css/{main,components}.css (§ 4.3, GUI-08)";
                }
            }
        }
    }
}

// 11c. Zero-Jump Scroll-Wiederherstellung in app.js (F-111 / F-130)
$appEntryPath = $rootDir . '/public/assets/js/app.js';
if (is_file($appEntryPath)) {
    $appEntryContent = (string) file_get_contents($appEntryPath);
    $posInitScroll = strpos($appEntryContent, 'initScrollPreservation();');
    $posEarlySidebar = strpos($appEntryContent, 'restoreSidebarStateEarly();');
    $posAwaitI18n = strpos($appEntryContent, 'await initI18n();');
    if ($posInitScroll === false || $posAwaitI18n === false || $posInitScroll > $posAwaitI18n) {
        $guiViolations[] = 'public/assets/js/app.js: initScrollPreservation() muss synchron vor await initI18n() ausgeführt werden (§ 5.9.3, F-111/F-130)';
    }
    if ($posEarlySidebar === false || $posAwaitI18n === false || $posEarlySidebar > $posAwaitI18n) {
        $guiViolations[] = 'public/assets/js/app.js: restoreSidebarStateEarly() muss synchron vor await initI18n() ausgeführt werden (§ 5.9.3, F-130)';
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
    if (preg_match('/\b(?:FROM|JOIN|INTO|UPDATE|TABLE)\s+[`"\[]?(?:irm_positions|irm_position_assignments)\b/i', $appContent, $mGhostTbl)) {
        $securityViolations[] = "$relApp: SQL-Verweis auf nicht-existierende Tabelle '{$mGhostTbl[0]}' gefunden (korrekt: org_positions / user_positions, ARCH-03)";
    }
}

// 12b-2. System-Admin-Isolation (`SEC-01`/`SEC-02`), Session-Schutz (`SEC-06`) & strenge KI-Timeouts (`AI-09`)
$userRepoContent = (string) file_get_contents($rootDir . '/app/Repositories/UserRepository.php');
if (preg_match('/function\s+countActiveAdmins\b.*?return\s+\(int\)/s', $userRepoContent, $mAdminCnt)) {
    $countAdminCode = (string) preg_replace('/\/\/[^\n]*|\/\*.*?\*\//s', '', $mAdminCnt[0]);
    if (str_contains($countAdminCode, 'base_role')) {
        $securityViolations[] = "app/Repositories/UserRepository.php: countActiveAdmins() darf ausschließlich r.slug = 'admin' zählen, niemals base_role (SEC-02)";
    }
}

$userCtrlContent = (string) file_get_contents($rootDir . '/app/Controllers/Admin/UserController.php');
if (preg_match('/function\s+resolveActorBaseRole\b.*?\n    \}/s', $userCtrlContent, $mActorRole)
    && !str_contains($mActorRole[0], "=== 'admin'")) {
    $securityViolations[] = "app/Controllers/Admin/UserController.php: resolveActorBaseRole() muss role_slug === 'admin' erzwingen und Custom-Rollen mit base_role='admin' herabstufen (SEC-01)";
}

$indexPhpContent = (string) file_get_contents($rootDir . '/public/index.php');
if (!str_contains($indexPhpContent, 'topology|blast-radius')) {
    $securityViolations[] = "public/index.php: Session-geschützte Browser-API /api/v1/cmdb/{id}/(topology|blast-radius) darf nicht vom Session-Start ausgeschlossen werden (SEC-06)";
}

require_once $rootDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($rootDir);
if (\App\Services\AiConfigurationService::MAX_SYNC_TIMEOUT_SECONDS > 5) {
    $securityViolations[] = "app/Services/AiConfigurationService.php: MAX_SYNC_TIMEOUT_SECONDS darf maximal 5 Sekunden betragen (Leitplanke 3, AI-09)";
}
foreach (\App\Enums\AiTask::cases() as $aiTaskCase) {
    if ($aiTaskCase->defaultTimeoutSeconds() > 5) {
        $securityViolations[] = "app/Enums/AiTask.php: Standard-Timeout für '{$aiTaskCase->value}' ({$aiTaskCase->defaultTimeoutSeconds()}s) überschreitet das strenge Limit von 5s (AI-09)";
    }
}
$llmViewContent = (string) file_get_contents($rootDir . '/views/admin/llm/index.php');
if (preg_match('/name="timeout_seconds"[^>]*max="30"/', $llmViewContent)) {
    $securityViolations[] = "views/admin/llm/index.php: timeout_seconds darf maximal max=\"5\" zulassen (Leitplanke 3, AI-09)";
}

// 12b-3. Welle-2-Guardrails: Portabilität (kein NOW(), keine Geistertabellen in TRANSFER_ORDER),
// keine UserRole::ADMIN-DTO-Defaults, keine TX im UserRepository, Rate-Limits & IIS-Header
foreach (['app/Repositories', 'app/Services'] as $nowScanDir) {
    $nowIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir . '/' . $nowScanDir));
    foreach ($nowIt as $f) {
        if (!$f->isFile() || $f->getExtension() !== 'php') {
            continue;
        }
        $rel = str_replace($rootDir . '/', '', $f->getPathname());
        $srcNoComments = (string) preg_replace('/\/\/[^\n]*|\/\*.*?\*\//s', '', (string) file_get_contents($f->getPathname()));
        if (preg_match('/\bNOW\s*\(\s*\)/', $srcNoComments)) {
            $securityViolations[] = "$rel: MySQL-spezifisches NOW() gefunden – parametrisierten UTC-Zeitstempel verwenden (ARCH-09)";
        }
    }
}

$dtoIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir . '/app/DTOs'));
foreach ($dtoIt as $f) {
    if (!$f->isFile() || $f->getExtension() !== 'php') {
        continue;
    }
    $rel = str_replace($rootDir . '/', '', $f->getPathname());
    $src = (string) file_get_contents($f->getPathname());
    if (preg_match('/=\s*UserRole::ADMIN\b/', $src)) {
        $securityViolations[] = "$rel: Unsicherer Default-Parameter '= UserRole::ADMIN' in DTO gefunden (SEC-03)";
    }
}

if (preg_match('/->beginTransaction\s*\(/', $userRepoContent)) {
    $securityViolations[] = "app/Repositories/UserRepository.php: Repositories dürfen keine beginTransaction()-Steuerung enthalten (ARCH-10)";
}

$llmApiCtrlContent = (string) file_get_contents($rootDir . '/app/Controllers/Api/LlmApiController.php');
if (!str_contains($llmApiCtrlContent, 'RateLimiter::attempt(')) {
    $securityViolations[] = "app/Controllers/Api/LlmApiController.php: Rate-Limiting via RateLimiter::attempt() fehlt auf KI-Admin-API-Endpunkten (AI-05)";
}

$pwResetCtrlContent = (string) file_get_contents($rootDir . '/app/Controllers/PasswordResetController.php');
if (!str_contains($pwResetCtrlContent, "RateLimiter::attempt('auth_reset_password'")) {
    $securityViolations[] = "app/Controllers/PasswordResetController.php: Rate-Limiting fehlt auf submitResetPassword() (SEC-12)";
}

$oidcCtrlContent = (string) file_get_contents($rootDir . '/app/Controllers/Admin/OidcSecurityController.php');
if (preg_match('/echo\s+json_encode\s*\(/', $oidcCtrlContent)) {
    $securityViolations[] = "app/Controllers/Admin/OidcSecurityController.php: Direkte JSON-Ausgabe via echo json_encode() statt Response::json() (ARCH-11)";
}

$transferOrder = (new \App\Services\DatabaseMigrationService())->getTableTransferOrder();
foreach (['data_transfer_profiles', 'data_transfer_logs', 'system_modules'] as $ghostTable) {
    if (in_array($ghostTable, $transferOrder, true)) {
        $securityViolations[] = "app/Services/DatabaseMigrationService.php: Nicht-existierende Geistertabelle '{$ghostTable}' in TRANSFER_ORDER gefunden (ARCH-07)";
    }
}

$bareMetalContent = (string) file_get_contents($rootDir . '/app/Services/BareMetalSetupService.php');
if (str_contains($bareMetalContent, 'value="SAMEORIGIN"') || str_contains($bareMetalContent, "frame-ancestors 'self'")) {
    $securityViolations[] = "app/Services/BareMetalSetupService.php: Fallback-IIS-web.config nutzt veraltetes SAMEORIGIN/frame-ancestors 'self' statt DENY/'none' (SEC-13)";
}

// 12b-4. Security-Audit Phase-4-Guardrails (Wellen 1-4)
foreach (['app/Controllers/ChangeController.php', 'app/Controllers/Api/UserUiPreferenceApiController.php'] as $roleSlugCtrl) {
    $ctrlSrc = (string) file_get_contents($rootDir . '/' . $roleSlugCtrl);
    if (preg_match("/Session::get\s*\(\s*['\"]base_role['\"]/", $ctrlSrc)) {
        $securityViolations[] = "{$roleSlugCtrl}: Verbotene Admin-/Rollenprüfung auf Session::get('base_role') statt role_slug (SA-M01)";
    }
}

$vulnAdminView = (string) file_get_contents($rootDir . '/views/admin/vulnerabilities/index.php');
if (str_contains($vulnAdminView, 'name="verify_tls"')) {
    $securityViolations[] = "views/admin/vulnerabilities/index.php: Unwirksamer verify_tls-Toggle darf nicht wieder eingeführt werden (SA-L04)";
}

foreach (['docker/apache-security.conf', 'public/.htaccess'] as $apacheCfgRel) {
    $apacheCfg = (string) file_get_contents($rootDir . '/' . $apacheCfgRel);
    if (!str_contains($apacheCfg, '(?!well-known(?:/|$))') || !str_contains($apacheCfg, '(?i)')) {
        $securityViolations[] = "{$apacheCfgRel}: Case-insensitive (?i) oder präziser (?!well-known(?:/|\$))-Guard fehlt (SA-M20)";
    }
}

foreach (glob($rootDir . '/.github/workflows/*.yml') ?: [] as $wfPath) {
    $wfRel = str_replace($rootDir . '/', '', $wfPath);
    $wfSrc = (string) file_get_contents($wfPath);
    if (!preg_match('/^permissions:\s*\{\}\s*$/m', $wfSrc)) {
        $securityViolations[] = "{$wfRel}: Top-Level 'permissions: {}' fehlt im GitHub-Actions-Workflow (SA-M21)";
    }
    if (preg_match('/^\s*uses:\s*[^#\n]+@v[0-9]+/m', $wfSrc)) {
        $securityViolations[] = "{$wfRel}: Ungepinnte GitHub-Action (@vN statt 40-stelligem Commit-SHA) gefunden (SA-M21)";
    }
}

$grantCliSrc = (string) file_get_contents($rootDir . '/cli/generate_db_grants.php');
if (!str_contains($grantCliSrc, 'is_link(')) {
    $securityViolations[] = "cli/generate_db_grants.php: Symlink-Schutz is_link() vor Ausgabedatei-Schreibzugriff fehlt (SA-I02)";
}

$composeYmlSrc = (string) file_get_contents($rootDir . '/docker-compose.yml');
if (!str_contains($composeYmlSrc, '${APP_BIND_IP:-127.0.0.1}')) {
    $securityViolations[] = "docker-compose.yml: Web-Port muss standardmäßig auf Loopback (\${APP_BIND_IP:-127.0.0.1}) gebunden sein (SA-L06)";
}

$sbomScriptSrc = (string) file_get_contents($rootDir . '/bin/serviceanker-linux-sbom.sh');
if (!str_contains($sbomScriptSrc, 'CURL_PROTO="=https"') || !str_contains($sbomScriptSrc, '--proto "$CURL_PROTO"')) {
    $securityViolations[] = "bin/serviceanker-linux-sbom.sh: HTTPS-Standard (CURL_PROTO=\"=https\" + --proto) fehlt (SA-L07)";
}

// 12b-5. Nacktes nicht-portables CURRENT_DATE (ohne Klammern) in Repositories/Services sowie JS-/Shell-Syntaxprüfung
foreach (['app/Repositories', 'app/Services'] as $dateScanDir) {
    $dateIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir . '/' . $dateScanDir));
    foreach ($dateIt as $f) {
        if (!$f->isFile() || $f->getExtension() !== 'php') {
            continue;
        }
        $rel = str_replace($rootDir . '/', '', $f->getPathname());
        $srcNoComments = (string) preg_replace('/\/\/[^\n]*|\/\*.*?\*\//s', '', (string) file_get_contents($f->getPathname()));
        if (preg_match('/\bCURRENT_DATE\b(?!\s*\()/', $srcNoComments)) {
            $securityViolations[] = "{$rel}: Nicht-portables nacktes CURRENT_DATE gefunden – parametrisiertes UTC-Datum verwenden (SA-I01)";
        }
    }
}

$hasNode = false;
$nodeOut = [];
$nodeExit = 1;
@exec('node --version 2>&1', $nodeOut, $nodeExit);
$hasNode = ($nodeExit === 0);
if ($hasNode && is_dir($rootDir . '/public/assets/js')) {
    $jsSyntaxIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir . '/public/assets/js'));
    foreach ($jsSyntaxIt as $f) {
        if (!$f->isFile() || $f->getExtension() !== 'js') {
            continue;
        }
        $rel = str_replace($rootDir . '/', '', $f->getPathname());
        $chkOut = [];
        $chkExit = 0;
        @exec('node --check ' . escapeshellarg($f->getPathname()) . ' 2>&1', $chkOut, $chkExit);
        if ($chkExit !== 0) {
            $securityViolations[] = "{$rel}: JavaScript-Syntaxfehler (node --check fehlgeschlagen, SA-M19)";
        }
    }
}

$bashOut = [];
$bashExit = 1;
@exec('bash --version 2>&1', $bashOut, $bashExit);
if ($bashExit === 0) {
    $shellTargets = array_merge([$rootDir . '/deploy.sh'], glob($rootDir . '/bin/*.sh') ?: []);
    foreach ($shellTargets as $shPath) {
        if (!is_file($shPath)) {
            continue;
        }
        $rel = str_replace($rootDir . '/', '', $shPath);
        $shOut = [];
        $shExit = 0;
        @exec('bash -n ' . escapeshellarg($shPath) . ' 2>&1', $shOut, $shExit);
        if ($shExit !== 0) {
            $securityViolations[] = "{$rel}: Shell-Syntaxfehler (bash -n fehlgeschlagen)";
        }
    }
}

$deployPs1Path = $rootDir . '/deploy.ps1';
if (is_file($deployPs1Path)) {
    $deployPs1Raw = (string) file_get_contents($deployPs1Path);
    if (!str_starts_with($deployPs1Raw, "\xEF\xBB\xBF")) {
        $securityViolations[] = "deploy.ps1: UTF-8-BOM (\\xEF\\xBB\\xBF) am Dateianfang fehlt (erforderlich für Windows PowerShell 5.1)";
    }
}

// 12b-6. Security-Audit v1.6.1 Regressions-Guardrails (Phase 1-3)
$auditAppIter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootDir . '/app', FilesystemIterator::SKIP_DOTS)
);
foreach ($auditAppIter as $auditAppFile) {
    if (!$auditAppFile instanceof SplFileInfo || $auditAppFile->getExtension() !== 'php') {
        continue;
    }
    $relAuditApp = str_replace('\\', '/', substr($auditAppFile->getPathname(), strlen($rootDir) + 1));
    $auditAppSrc = (string) file_get_contents($auditAppFile->getPathname());
    $auditSrcNoComments = (string) preg_replace('/\/\/[^\n]*|\/\*.*?\*\//s', '', $auditAppSrc);
    if ($relAuditApp !== 'app/Core/DatabaseConnection.php' && preg_match('/get_class\s*\([^)]*pdo[^)]*\)\s*[!=]==\s*(?:\\\\)?PDO::class/i', $auditSrcNoComments)) {
        $securityViolations[] = "{$relAuditApp}: Fehlerhafte PDO-Subklassen-Prüfung via get_class(...pdo) === PDO::class gefunden – bitte DatabaseConnection::isRealConnection() verwenden (SA-AUD-H01)";
    }
    if (preg_match('/->\s*resolveVisibleServiceCenterIdsForUser\s*\(/', $auditSrcNoComments)) {
        $securityViolations[] = "{$relAuditApp}: Aufruf der nicht-existenten Methode resolveVisibleServiceCenterIdsForUser() gefunden – bitte resolveAccessibleCenterIds() nutzen (SA-AUD-L05)";
    }
}

$urlSafetySrc = (string) file_get_contents($rootDir . '/app/Core/UrlSafetyValidator.php');
if (!str_contains($urlSafetySrc, 'CURLOPT_PROXY') || !str_contains($urlSafetySrc, 'CURLOPT_NOPROXY')) {
    $securityViolations[] = "app/Core/UrlSafetyValidator.php: Explizite Proxy-Deaktivierung (CURLOPT_PROXY + CURLOPT_NOPROXY) in applyCurlOptions() fehlt (SA-AUD-H02)";
}

$procApiCtrlSrc = (string) file_get_contents($rootDir . '/app/Controllers/Api/AppProcurementApiController.php');
if (!preg_match('/^use\s+App\\\\Exceptions\\\\ValidationException\s*;/m', $procApiCtrlSrc)) {
    $securityViolations[] = "app/Controllers/Api/AppProcurementApiController.php: Fehlender Import 'use App\\Exceptions\\ValidationException;' (SA-AUD-M06)";
}

$dockerignorePath = $rootDir . '/.dockerignore';
if (is_file($dockerignorePath)) {
    $dockerignoreSrc = (string) file_get_contents($dockerignorePath);
    foreach ([
        'storage/attachments/*',
        'storage/contract_attachments/*',
        'storage/procurement_attachments/*',
        'storage/mail_quarantine/*',
        'storage/ssl/*',
        'storage/logs/*',
    ] as $requiredIgnore) {
        if (!str_contains($dockerignoreSrc, $requiredIgnore)) {
            $securityViolations[] = ".dockerignore: Sensibles Speicherverzeichnis '{$requiredIgnore}' muss ausgeschlossen sein (SA-AUD-M14)";
        }
    }
}

if (!str_contains($sbomScriptSrc, '-L "$OUTPUT_FILE"') || !str_contains($sbomScriptSrc, '--tlsv1.2')) {
    $securityViolations[] = "bin/serviceanker-linux-sbom.sh: Symlink-Schutz (-L \"\$OUTPUT_FILE\") oder --tlsv1.2 fehlt (SA-AUD-L09)";
}

$setupBaremetalSrc = (string) file_get_contents($rootDir . '/cli/setup_baremetal.php');
if (preg_match('/substr\s*\(\s*\$key\s*,\s*0\s*,\s*8\s*\)/', $setupBaremetalSrc)) {
    $securityViolations[] = "cli/setup_baremetal.php: APP_KEY-Präfix darf nicht im Klartext ausgegeben werden (SA-AUD-L09)";
}

$dockerfileSrc = (string) file_get_contents($rootDir . '/Dockerfile');
if (!preg_match('/^ARG\s+PHP_BASE_IMAGE=[^\s]+@sha256:[a-f0-9]{64}\s*$/m', $dockerfileSrc)) {
    $securityViolations[] = "Dockerfile: PHP_BASE_IMAGE muss per unveränderlichem @sha256-Digest gepinnt sein (SA-AUD-L09)";
}
if (!preg_match('/^\s*image:\s*mysql:[^\s]+@sha256:[a-f0-9]{64}\s*$/m', $composeYmlSrc)
    || !preg_match('/^\s*image:\s*axllent\/mailpit:[^\s]+@sha256:[a-f0-9]{64}\s*$/m', $composeYmlSrc)) {
    $securityViolations[] = "docker-compose.yml: Basis-Images (mysql, axllent/mailpit) müssen per unveränderlichem @sha256-Digest gepinnt sein (SA-AUD-L09)";
}

$docsReqPath = $rootDir . '/website/requirements-docs.txt';
if (!is_file($docsReqPath)) {
    $securityViolations[] = "website/requirements-docs.txt fehlt – MkDocs-Abhängigkeiten müssen mit SHA-256-Hashes gepinnt sein (SA-AUD-L09)";
} else {
    $docsReqLines = file($docsReqPath, FILE_IGNORE_NEW_LINES) ?: [];
    $reqPkgCount = 0;
    $reqCurrentPkg = null;
    $reqCurrentHashes = 0;
    foreach ($docsReqLines as $reqLineIdx => $reqRawLine) {
        $reqTrim = trim($reqRawLine);
        if ($reqTrim === '' || str_starts_with($reqTrim, '#')) {
            continue;
        }
        if (str_starts_with($reqTrim, '--hash=')) {
            if ($reqCurrentPkg === null || !preg_match('/^--hash=sha256:[a-f0-9]{64}(?:\s+\\\\)?$/', $reqTrim)) {
                $securityViolations[] = "website/requirements-docs.txt:" . ($reqLineIdx + 1) . ": Ungültiger SHA-256-Hash-Eintrag (SA-AUD-L09)";
            } else {
                $reqCurrentHashes++;
            }
            continue;
        }
        if ($reqCurrentPkg !== null && $reqCurrentHashes === 0) {
            $securityViolations[] = "website/requirements-docs.txt: Paket '{$reqCurrentPkg}' besitzt keinen SHA-256-Hash (SA-AUD-L09)";
        }
        if (!preg_match('/^[A-Za-z0-9_.-]+==[A-Za-z0-9_.-]+\s+\\\\$/', $reqTrim)) {
            $securityViolations[] = "website/requirements-docs.txt:" . ($reqLineIdx + 1) . ": Ungepinnter oder ungültiger Paket-Eintrag (SA-AUD-L09)";
            $reqCurrentPkg = null;
            $reqCurrentHashes = 0;
            continue;
        }
        $reqCurrentPkg = $reqTrim;
        $reqCurrentHashes = 0;
        $reqPkgCount++;
    }
    if ($reqCurrentPkg !== null && $reqCurrentHashes === 0) {
        $securityViolations[] = "website/requirements-docs.txt: Paket '{$reqCurrentPkg}' besitzt keinen SHA-256-Hash (SA-AUD-L09)";
    }
    if ($reqPkgCount < 1) {
        $securityViolations[] = "website/requirements-docs.txt enthält keine gepinnten Pakete (SA-AUD-L09)";
    }
}
foreach (['.github/workflows/documentation-check.yml', '.github/workflows/pages.yml'] as $mkdocsWfRel) {
    $mkdocsWfSrc = (string) file_get_contents($rootDir . '/' . $mkdocsWfRel);
    if (!str_contains($mkdocsWfSrc, 'pip install --require-hashes -r website/requirements-docs.txt')) {
        $securityViolations[] = "{$mkdocsWfRel}: MkDocs-Installation muss 'pip install --require-hashes -r website/requirements-docs.txt' verwenden (SA-AUD-L09)";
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
    if (in_array($cspRel, ['public/web.config', 'app/Services/BareMetalSetupService.php'], true)
        && preg_match('/<(?:remove|add)\s+name="Content-Security-Policy"/i', $cspContent)) {
        $securityViolations[] = "$cspRel: IIS setzt/entfernt Content-Security-Policy statisch in customHeaders statt bedingt via outboundRules (überschreibt PHP CSP: sandbox)";
    }
    if ($cspRel === 'public/web.config'
        && (!str_contains($cspContent, 'RESPONSE_Content_Security_Policy') || !str_contains($cspContent, 'pattern="^$"'))) {
        $securityViolations[] = "$cspRel: IIS outboundRules-Fallback für RESPONSE_Content_Security_Policy (pattern=\"^\$\") fehlt";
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

// 14. Prüfe zentrale SemVer-2.0.0-Projektversion (VERSION <-> CHANGELOG.md inkl. Kategorien & Vergleichslinks) sowie einheitlichen 4-Zeilen-Kopfbereich aller verwalteten Dokumente (DE & EN)
{
    require_once $rootDir . '/app/Core/Autoloader.php';
    \App\Core\Autoloader::register($rootDir);

    $headerViolations = [];
    $versionFile = \App\Core\AppVersion::versionFilePath($rootDir);
    $projectVersion = \App\Core\AppVersion::readFromFile($versionFile);

    if ($projectVersion === null) {
        $headerViolations[] = "VERSION fehlt oder enthält keine gültige SemVer-2.0.0-Version (erwartet MAJOR.MINOR.PATCH ohne führende Nullen)";
    } else {
        $changelogPath = $rootDir . '/CHANGELOG.md';
        if (!is_file($changelogPath)) {
            $headerViolations[] = "CHANGELOG.md fehlt – Versionsabgleich mit VERSION ({$projectVersion}) nicht möglich";
        } else {
            $changelogContent = (string) file_get_contents($changelogPath);
            foreach (\App\Core\DocumentationHeaderValidator::validateChangelog($changelogContent, $projectVersion) as $changelogViolation) {
                $headerViolations[] = $changelogViolation;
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
        $errors[] = "Verstöße gegen zentrale SemVer-2.0.0-Projektversionierung, CHANGELOG.md-Schema & einheitlichen Dokumentations-Kopfbereich:\n  - "
            . implode("\n  - ", array_slice($headerViolations, 0, 25))
            . (count($headerViolations) > 25 ? "\n  ... (+" . (count($headerViolations) - 25) . " weitere)" : '');
    } else {
        $managedCount = count(\App\Core\DocumentationHeaderValidator::managedDocuments());
        echo "[OK] SemVer-2.0.0-Projektversion ({$projectVersion}, CHANGELOG.md inkl. Kategorien & Vergleichslinks) sowie 4-Zeilen-Kopfbereich für alle {$managedCount} verwalteten DE/EN-Dokumente verifiziert." . PHP_EOL;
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

// 16. Import-/Export-Abdeckung & Fachbereichs-Schema-Synchronisation (F-136)
require_once $rootDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($rootDir);
$importExportSync = \App\Core\ImportExportSchemaSyncValidator::validate($rootDir);
if (!$importExportSync['ok']) {
    $errors[] = "Import-/Export-Schema- oder Fachbereichs-Drift festgestellt (App\\Core\\ImportExportSchemaSyncValidator):\n  - "
        . implode("\n  - ", $importExportSync['violations']);
} else {
    $ieStats = $importExportSync['stats'];
    echo sprintf(
        "[OK] Import-/Export-Abdeckung & Fachbereichs-Schema synchron (%d Domänen, %d Zielobjekte, %d SQL-Spalten, %d Enums, %d SystemModule, 0 Drift)." . PHP_EOL,
        $ieStats['domains'],
        $ieStats['entities'],
        $ieStats['columns_checked'],
        $ieStats['enums_checked'],
        $ieStats['modules_checked']
    );
    $checksPassed++;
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
    echo "Bitte aktualisiere 'docs/TECHNICAL_DOCUMENTATION.md', 'docs/ADMIN_MANUAL.md', 'docs/USER_MANUAL.md' bzw. 'docs/roadmap.md', bevor du Änderungen committest." . PHP_EOL;
    exit(1);
}

echo "=========================================================" . PHP_EOL;
echo " [ERFOLG] Alle $checksPassed Prüfungen bestanden! Gesamtdokumentation, Handbücher & Roadmap sind synchron." . PHP_EOL;
echo "=========================================================" . PHP_EOL;
exit(0);
