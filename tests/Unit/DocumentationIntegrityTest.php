<?php
declare(strict_types=1);

namespace Tests\Unit;

use RuntimeException;

/**
 * Unit-Test zur Sicherstellung der Dokumentationsintegrität (Documentation-as-Code).
 * Schlägt fehl, sobald neue Services, CLI-Worker, SQL-Migrationen oder ENV-Variablen
 * hinzugefügt werden, ohne dass docs/TECHNICAL_DOCUMENTATION.md aktualisiert wurde.
 */
final class DocumentationIntegrityTest
{
    private string $rootDir;
    private string $docPath;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        $this->docPath = $this->rootDir . '/docs/TECHNICAL_DOCUMENTATION.md';
    }

    public function runAll(): void
    {
        $this->testDocumentationFileExistsAndIsComprehensive();
        $this->testAllSqlMigrationsAreDocumented();
        $this->testAllCliScriptsAreDocumented();
        $this->testAllDomainServicesAreDocumented();
        $this->testAllEnvironmentVariablesAreDocumented();

        echo "[OK] DocumentationIntegrityTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testDocumentationFileExistsAndIsComprehensive(): void
    {
        if (!file_exists($this->docPath)) {
            throw new RuntimeException("docs/TECHNICAL_DOCUMENTATION.md existiert nicht.");
        }
        $this->assertions++;

        $size = filesize($this->docPath);
        if ($size === false || $size < 10000) {
            throw new RuntimeException("docs/TECHNICAL_DOCUMENTATION.md ist zu klein oder unvollständig (< 10 KB).");
        }
        $this->assertions++;
    }

    private function testAllSqlMigrationsAreDocumented(): void
    {
        $doc = (string) file_get_contents($this->docPath);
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
        $doc = (string) file_get_contents($this->docPath);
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
        $doc = (string) file_get_contents($this->docPath);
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
        $doc = (string) file_get_contents($this->docPath);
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
}
