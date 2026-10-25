<?php
declare(strict_types=1);

/**
 * ServiceAnker – Documentation Integrity Verifier (Documentation-as-Code)
 *
 * Stellt sicher, dass bei Code- und Architektur-Änderungen die technische
 * Dokumentation in docs/TECHNICAL_DOCUMENTATION.md stets synchron gehalten wird.
 *
 * Prüfkriterien:
 * 1. Existenz & Mindestgröße von docs/TECHNICAL_DOCUMENTATION.md
 * 2. Vollständige Erfassung aller SQL-Migrationen (database/migrations/*.sql)
 * 3. Vollständige Erfassung aller CLI-Worker & Cronjobs (cli/*.php)
 * 4. Vollständige Erfassung aller Services (app/Services/*.php)
 * 5. Vollständige Erfassung aller Umgebungsvariablen (.env.example)
 *
 * Exit-Codes:
 * 0 = Alle Prüfungen erfolgreich bestanden
 * 1 = Mindestens ein Dokumentationsmangel festgestellt
 */

$rootDir = dirname(__DIR__);
$docPath = $rootDir . '/docs/TECHNICAL_DOCUMENTATION.md';

$errors = [];
$checksPassed = 0;

echo "=========================================================" . PHP_EOL;
echo " ServiceAnker – Documentation Integrity Verification     " . PHP_EOL;
echo "=========================================================" . PHP_EOL . PHP_EOL;

// 1. Prüfe Existenz der Hauptdokumentation
if (!file_exists($docPath)) {
    echo "[FAIL] docs/TECHNICAL_DOCUMENTATION.md wurde nicht gefunden!" . PHP_EOL;
    exit(1);
}

$docContent = (string) file_get_contents($docPath);
if (strlen($docContent) < 1000) {
    echo "[FAIL] docs/TECHNICAL_DOCUMENTATION.md ist auffällig kurz (< 1000 Bytes)!" . PHP_EOL;
    exit(1);
}
echo "[OK] Hauptdokumentation vorhanden (" . number_format(strlen($docContent), 0, ',', '.') . " Bytes)." . PHP_EOL;
$checksPassed++;

// 2. Prüfe SQL-Migrationen
$migrations = glob($rootDir . '/database/migrations/*.sql');
$missingMigrations = [];
if ($migrations !== false) {
    foreach ($migrations as $migrationFile) {
        $basename = basename($migrationFile);
        if (strpos($docContent, $basename) === false) {
            $missingMigrations[] = $basename;
        }
    }
}
if (!empty($missingMigrations)) {
    $errors[] = "Fehlende Dokumentation für folgende SQL-Migrationen:\n  - " . implode("\n  - ", $missingMigrations);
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
        if (strpos($docContent, $basename) === false) {
            $missingCli[] = $basename;
        }
    }
}
if (!empty($missingCli)) {
    $errors[] = "Fehlende Dokumentation für folgende CLI-Skripte:\n  - " . implode("\n  - ", $missingCli);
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
        if (strpos($docContent, $className) === false) {
            $missingServices[] = $className;
        }
    }
}
if (!empty($missingServices)) {
    $errors[] = "Fehlende Dokumentation für folgende Services:\n  - " . implode("\n  - ", $missingServices);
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
        if ($varName !== '' && strpos($docContent, $varName) === false) {
            $missingEnvVars[] = $varName;
        }
    }
}
if (!empty($missingEnvVars)) {
    $errors[] = "Fehlende Dokumentation für folgende Umgebungsvariablen (.env.example):\n  - " . implode("\n  - ", $missingEnvVars);
} else {
    echo "[OK] Alle Umgebungsvariablen aus .env.example sind dokumentiert." . PHP_EOL;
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
    echo "Bitte aktualisieren Sie 'docs/TECHNICAL_DOCUMENTATION.md', bevor Sie Änderungen committen." . PHP_EOL;
    exit(1);
}

echo "=========================================================" . PHP_EOL;
echo " [ERFOLG] Alle $checksPassed Prüfungen bestanden! Dokumentation ist synchron." . PHP_EOL;
echo "=========================================================" . PHP_EOL;
exit(0);
