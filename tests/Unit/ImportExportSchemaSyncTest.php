<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ImportExportSchemaSyncValidator;
use App\Enums\ContractType;
use App\Enums\SystemModule;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für den automatisierten Import-/Export-Drift- & Schema-Coverage-Wächter
 * (`App\Core\ImportExportSchemaSyncValidator`, Check #16 in `bin/verify_docs.php`).
 *
 * Belegt sowohl die 100-%-Synchronität des realen Repositories als auch die zuverlässige
 * Drift-Erkennung bei neuen SQL-Spalten, entfernten Spalten, neuen Enum-Werten, neuen
 * SystemModulen und Migrationen mit CREATE/ALTER/DROP/PREPARE.
 */
final class ImportExportSchemaSyncTest
{
    private int $assertions = 0;
    private string $rootDir;
    /** @var list<string> */
    private array $tempDirs = [];

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        try {
            $this->testLiveCodebasePassesFullSyncValidation();
            $this->testMigrationColumnExtractorHandlesCreateAlterPrepareAndDrop();
            $this->testDetectsNewUntrackedColumnAndStaleMappingsOrExclusions();
            $this->testDetectsMissingEnumCaseInHandlerOptions();
            $this->testDetectsUnclassifiedOrInvalidSystemModule();
        } finally {
            foreach ($this->tempDirs as $dir) {
                $this->removeDir($dir);
            }
        }

        echo "✅ [OK] ImportExportSchemaSyncTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
        $this->assertions++;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion failed ({$message}): expected " . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
        $this->assertions++;
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/sa_ie_sync_' . bin2hex(random_bytes(5));
        mkdir($dir, 0750, true);
        $this->tempDirs[] = $dir;
        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $p = $dir . '/' . $entry;
            if (is_dir($p)) {
                $this->removeDir($p);
            } else {
                @unlink($p);
            }
        }
        @rmdir($dir);
    }

    private function testLiveCodebasePassesFullSyncValidation(): void
    {
        $res = ImportExportSchemaSyncValidator::validate($this->rootDir);
        $this->assert($res['ok'], 'Live-Codebase besteht vollständige Import/Export-Schema-Synchronitätsprüfung: ' . implode(' | ', $res['violations']));
        $this->assertSame([], $res['violations'], '0 Drift-Verstöße im Live-Repository');
        $this->assertSame(7, $res['stats']['domains'], 'Alle 7 Import/Export-Fachbereiche geprüft');
        $this->assertSame(16, $res['stats']['entities'], 'Alle 16 Zielobjekte geprüft');
        $this->assertSame(16, $res['stats']['tables'], 'Alle 16 Zielobjekt-Tabellen geprüft');
        $this->assert($res['stats']['columns_checked'] >= 200, 'Mindestens 200 SQL-Spalten aus Migrationen geprüft');
        $this->assertSame(15, $res['stats']['enums_checked'], 'Alle 15 Fachbereichs-Enums geprüft');
        $this->assertSame(count(SystemModule::cases()), $res['stats']['modules_checked'], 'Alle SystemModule geprüft');
    }

    private function testMigrationColumnExtractorHandlesCreateAlterPrepareAndDrop(): void
    {
        $dir = $this->makeTempDir();
        file_put_contents($dir . '/001_base.sql', <<<'SQL'
CREATE TABLE IF NOT EXISTS `contracts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `contract_number` VARCHAR(64) NOT NULL,
    `legacy_col` VARCHAR(50) NULL,
    INDEX `idx_cnum` (`contract_number`)
) ENGINE=InnoDB;
SQL);
        file_put_contents($dir . '/002_alter_and_prepare.sql', <<<'SQL'
-- Kommentar mit `fake_col` INT
ALTER TABLE `contracts`
    ADD COLUMN `sap_order_number` VARCHAR(64) NULL,
    DROP COLUMN `legacy_col`;

SET @sql = 'ALTER TABLE `contracts` ADD COLUMN `warranty_end_date` DATE NULL COMMENT ''Garantie''';
PREPARE stmt FROM @sql;
EXECUTE stmt;
SQL);

        $extracted = ImportExportSchemaSyncValidator::extractTableColumnsFromMigrations($dir, ['contracts']);
        $cols = $extracted['contracts'] ?? [];
        $this->assert(in_array('id', $cols, true), 'CREATE TABLE Basis-Spalte id erkannt');
        $this->assert(in_array('contract_number', $cols, true), 'CREATE TABLE Spalte contract_number erkannt');
        $this->assert(in_array('sap_order_number', $cols, true), 'ALTER TABLE ADD COLUMN sap_order_number erkannt');
        $this->assert(in_array('warranty_end_date', $cols, true), 'Bedingtes PREPARE ADD COLUMN warranty_end_date erkannt');
        $this->assert(!in_array('legacy_col', $cols, true), 'DROP COLUMN legacy_col sauber entfernt');
        $this->assert(!in_array('fake_col', $cols, true), 'SQL-Kommentare erzeugen keine Scheinspalten');
    }

    private function testDetectsNewUntrackedColumnAndStaleMappingsOrExclusions(): void
    {
        // 1. Neue unabgedeckte Fachspalte löst sofort Drift-Alarm aus
        $violationsNew = ImportExportSchemaSyncValidator::validateTableColumns(
            table:            'configuration_items',
            targetKey:        'cmdb:configuration_item',
            sqlColumns:       ['id', 'ci_number', 'owner_id', 'warranty_end_date'],
            availableFields:  ['ci_number' => [], 'owner_email' => []],
            columnToFieldMap: ['owner_id' => ['owner_email']],
            excludedColumns:  ['id' => 'Primärschlüssel'],
        );
        $this->assertSame(1, count($violationsNew), 'Neue unabgedeckte Spalte warranty_end_date meldet exakt 1 Drift-Verstoß');
        $this->assert(str_contains($violationsNew[0], 'configuration_items.warranty_end_date'), 'Fehlermeldung nennt Tabelle & Spalte');

        // 2. Veralteter Ausschluss + veraltetes Spalten-Mapping + totes Zielfeld werden erkannt
        $violationsStale = ImportExportSchemaSyncValidator::validateTableColumns(
            table:            'contracts',
            targetKey:        'contracts:contract',
            sqlColumns:       ['id', 'responsible_user_id'],
            availableFields:  ['contract_number' => []],
            columnToFieldMap: [
                'responsible_user_id' => ['nonexistent_field'],
                'removed_fk_col'      => ['contract_number'],
            ],
            excludedColumns:  [
                'id'               => 'Primärschlüssel',
                'dropped_old_col'  => 'Altlast',
            ],
        );
        $this->assertSame(3, count($violationsStale), 'Totes Zielfeld, veraltetes Mapping und veralteter Ausschluss erzeugen 3 Meldungen');
    }

    private function testDetectsMissingEnumCaseInHandlerOptions(): void
    {
        // Alle ContractType-Werte außer 'framework' -> Drift muss erkannt werden
        $partialOptions = array_values(array_filter(
            array_map(static fn(ContractType $t): string => $t->value, ContractType::cases()),
            static fn(string $v): bool => $v !== ContractType::FRAMEWORK->value
        ));

        $violations = ImportExportSchemaSyncValidator::validateEnumFieldOptions(
            targetKey:       'contracts:contract',
            fieldKey:        'contract_type',
            enumClass:       ContractType::class,
            availableFields: ['contract_type' => ['options' => $partialOptions]],
        );
        $this->assertSame(1, count($violations), 'Fehlender Enum-Case in Handler-Options meldet exakt 1 Verstoß');
        $this->assert(str_contains($violations[0], 'FRAMEWORK'), 'Fehlermeldung benennt fehlenden Enum-Case FRAMEWORK');
    }

    private function testDetectsUnclassifiedOrInvalidSystemModule(): void
    {
        $coverage = ImportExportSchemaSyncValidator::SYSTEM_MODULE_COVERAGE;
        unset($coverage[SystemModule::CMDB->value]);
        $coverage['obsolete_module'] = ['domain' => null, 'reason' => 'Alt'];
        $coverage[SystemModule::IRM->value] = ['domain' => 'nonexistent_domain', 'reason' => 'Ungültig'];

        $violations = [];
        ImportExportSchemaSyncValidator::validateSystemModuleCoverage(SystemModule::cases(), $coverage, $violations);

        $this->assertSame(3, count($violations), 'Fehlendes SystemModule, ungültige Domain und veralteter Eintrag melden exakt 3 Verstöße');
        $joined = implode("\n", $violations);
        $this->assert(str_contains($joined, 'SystemModule::CMDB'), 'Unbewertetes SystemModule::CMDB erkannt');
        $this->assert(str_contains($joined, 'nonexistent_domain'), 'Ungültige zugeordnete ImportExportDomain erkannt');
        $this->assert(str_contains($joined, 'obsolete_module'), 'Veraltetes Modul in SYSTEM_MODULE_COVERAGE erkannt');
    }
}

(new ImportExportSchemaSyncTest())->runAll();
