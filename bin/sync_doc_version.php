#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * ServiceAnker – Dokumentations-Versions-Synchronisation (Single Source of Truth: VERSION)
 *
 * Synchronisiert die Versionszeile (`> **Version:** X.Y.Z`) aller 86 verwalteten
 * DE- und EN-Dokumente unter `docs/` atomar mit der zentralen `VERSION`-Datei.
 *
 * Verwendung:
 *   php bin/sync_doc_version.php               # Liest VERSION und synchronisiert alle verwalteten Dokumente
 *   php bin/sync_doc_version.php --check       # Trockenlauf (Exit-Code 1 bei Abweichungen)
 *   php bin/sync_doc_version.php --set=1.2.0   # Aktualisiert VERSION und alle verwalteten Dokumente
 *   php bin/sync_doc_version.php --help        # Zeigt diese Hilfe an
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();

require_once $rootDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($rootDir);

use App\Core\AppVersion;
use App\Core\DocumentationHeaderValidator;

$args = array_slice($argv ?? [], 1);
$checkOnly = false;
$setVersion = null;

for ($i = 0; $i < count($args); $i++) {
    $arg = $args[$i];
    if ($arg === '--help' || $arg === '-h') {
        echo "ServiceAnker – Dokumentations-Versions-Synchronisation\n\n";
        echo "Verwendung:\n";
        echo "  php bin/sync_doc_version.php               Synchronisiert alle verwalteten Dokumente mit VERSION\n";
        echo "  php bin/sync_doc_version.php --check       Prüft ohne Schreibzugriff (Exit 1 bei Abweichung)\n";
        echo "  php bin/sync_doc_version.php --set=X.Y.Z   Schreibt VERSION und synchronisiert alle Dokumente\n";
        exit(0);
    }
    if ($arg === '--check') {
        $checkOnly = true;
        continue;
    }
    if (str_starts_with($arg, '--set=')) {
        $setVersion = trim(substr($arg, 6));
        continue;
    }
    if ($arg === '--set' && isset($args[$i + 1])) {
        $setVersion = trim($args[++$i]);
        continue;
    }

    fwrite(STDERR, "[FEHLER] Unbekannte Option: {$arg} (nutze --help für Hinweise)\n");
    exit(1);
}

if ($checkOnly && $setVersion !== null) {
    fwrite(STDERR, "[FEHLER] --check und --set können nicht gleichzeitig verwendet werden.\n");
    exit(1);
}

$versionFile = AppVersion::versionFilePath($rootDir);

if ($setVersion !== null) {
    if (!AppVersion::isValidSemVer($setVersion)) {
        fwrite(STDERR, "[FEHLER] Ungültige SemVer-2.0.0-Version '{$setVersion}'. Erwartet: MAJOR.MINOR.PATCH (ohne führende Nullen, optional -prerelease/+build).\n");
        exit(1);
    }
    if (file_put_contents($versionFile, $setVersion . "\n") === false) {
        fwrite(STDERR, "[FEHLER] Konnte VERSION-Datei nicht schreiben: {$versionFile}\n");
        exit(1);
    }
    AppVersion::resetCache();
    echo "[OK] VERSION auf {$setVersion} aktualisiert.\n";
    $targetVersion = $setVersion;
} else {
    $targetVersion = AppVersion::readFromFile($versionFile);
    if ($targetVersion === null) {
        fwrite(STDERR, "[FEHLER] VERSION-Datei fehlt oder enthält kein gültiges SemVer: {$versionFile}\n");
        exit(1);
    }
}

$managedDocs = DocumentationHeaderValidator::managedDocuments();
$updatedFiles = [];
$driftedFiles = [];
$failedFiles = [];

foreach ($managedDocs as $doc) {
    $relPath = $doc['relativePath'];
    $absPath = $rootDir . '/' . $relPath;

    if (!is_file($absPath) || !is_readable($absPath)) {
        $failedFiles[] = "{$relPath} (Datei fehlt oder nicht lesbar)";
        continue;
    }

    $original = (string) file_get_contents($absPath);
    $synced = DocumentationHeaderValidator::syncDocumentVersion($original, $targetVersion);
    if ($synced === null) {
        $failedFiles[] = "{$relPath} (kein konformer `> **Version:**`-Kopfbereich in Zeile 3)";
        continue;
    }

    if ($synced !== $original) {
        if ($checkOnly) {
            $driftedFiles[] = $relPath;
        } else {
            if (file_put_contents($absPath, $synced) === false) {
                $failedFiles[] = "{$relPath} (Schreibfehler)";
                continue;
            }
            $updatedFiles[] = $relPath;
        }
    }
}

if ($failedFiles !== []) {
    fwrite(STDERR, "[FEHLER] Folgende verwaltete Dokumente konnten nicht synchronisiert werden:\n");
    foreach ($failedFiles as $f) {
        fwrite(STDERR, "  - {$f}\n");
    }
    exit(1);
}

if ($checkOnly) {
    if ($driftedFiles !== []) {
        fwrite(STDERR, "[FEHLER] " . count($driftedFiles) . " Dokument(e) weichen von VERSION ({$targetVersion}) ab:\n");
        foreach ($driftedFiles as $d) {
            fwrite(STDERR, "  - {$d}\n");
        }
        fwrite(STDERR, "Führe 'php bin/sync_doc_version.php' aus, um die Kopfbereiche zu synchronisieren.\n");
        exit(1);
    }

    echo "[OK] Alle " . count($managedDocs) . " verwalteten Dokumente sind synchron mit VERSION ({$targetVersion}).\n";
    exit(0);
}

if ($updatedFiles === []) {
    echo "[OK] Alle " . count($managedDocs) . " verwalteten Dokumente waren bereits auf Version {$targetVersion}.\n";
} else {
    echo "[OK] " . count($updatedFiles) . " von " . count($managedDocs) . " Dokumenten auf Version {$targetVersion} aktualisiert.\n";
}

if ($setVersion !== null) {
    $changelogPath = $rootDir . '/CHANGELOG.md';
    $changelogVer = is_file($changelogPath)
        ? DocumentationHeaderValidator::extractLatestChangelogVersion((string) file_get_contents($changelogPath))
        : null;
    if ($changelogVer !== $targetVersion) {
        echo "[HINWEIS] CHANGELOG.md führt aktuell Release '" . ($changelogVer ?? 'unbekannt') . "'. Vergiss nicht, dort '## [{$targetVersion}]' einzutragen, bevor du 'php bin/verify_docs.php' ausführst.\n";
    }
}

exit(0);
