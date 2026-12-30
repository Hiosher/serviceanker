<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\CmdbTemplateController;
use App\Controllers\CmdbController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CmdbNumberingRuleDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCmdbTypeTemplateDto;
use App\DTOs\UpdateConfigurationItemDto;
use App\DTOs\Vulnerability\NormalizedScannerHostDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberField;
use App\Enums\CmdbNumberResetPeriod;
use App\Enums\CustomFieldType;
use App\Enums\ScannerIntegrationMode;
use App\Enums\ScannerProviderType;
use App\Exceptions\ValidationException;
use App\Models\CmdbTypeTemplate;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Models\VulnerabilityScannerConnector;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbApiKeyRepository;
use App\Repositories\CmdbNumberSequenceRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Repositories\VulnerabilityFindingRepository;
use App\Repositories\VulnerabilityScannerRepository;
use App\Services\AuditLoggerService;
use App\Services\CmdbDiscoveryService;
use App\Services\CmdbNumberingService;
use App\Services\CmdbService;
use App\Services\DatabaseMigrationService;
use App\Services\ImportExport\CmdbImportExportHandler;
use App\Services\VulnerabilityAssetMatcherService;
use App\Services\VulnerabilityService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Unit- & Integrations-Tests für F-107 (CMDB-Nummernkreise in Typ-Vorlagen):
 * - Multi-DBMS Migration 091 & DatabaseMigrationService::TRANSFER_ORDER
 * - Multi-DBMS SQL-Dialekte im CmdbNumberSequenceRepository (MySQL, PostgreSQL, MS SQL Server, SQLite)
 * - Muster-Validierung, Platzhalter, Überlauf & Reset-Plausibilität
 * - Persistente Zähler, Perioden-Resets (never / yearly / monthly), Kollisions-Skip & Keine Wiederverwendung
 * - Gemeinsamer Inventar-Zählerkreis (_shared) inkl. Reset-Synchronisation & Konfliktprüfung
 * - Manuelle Überschreibung, serverseitige Sperre & Zähler-Unveränderlichkeit
 * - Bearbeiten-Formular: Bestandsnummern unverändert, On-Save-Nachgenerierung leerer Inventarnummern
 * - Integration in die internen Anlagewege (Web-UI, CSV-Import, Discovery-API, Beschaffung, Scanner)
 * - Controller-Endpunkt /cmdb/number-preview, Admin-Controller & Views
 */
final class CmdbNumberingTemplatesTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_save_path('/tmp');
            @Session::start();
        }

        echo "⏳ Starte Tests für F-107 CMDB-Nummernkreise in Typ-Vorlagen...\n";

        $this->testMigrationFilesAndTransferOrder();
        $this->testSequenceRepositoryMultiDbmsLockingAndAllowlist();
        $this->testPatternValidationAndFormatting();
        $this->testSequentialGenerationResetAndCollisionSkip();
        $this->testManualOverrideAndLockEnforcement();
        $this->testSharedInventoryCounterCircleAndSync();
        $this->testAdminCounterOverrideAndAuditLog();
        $this->testEditKeepsExistingNumbersAndGeneratesEmptyAssetTagOnSave();
        $this->testAutomatedChannelsCsvDiscoveryProcurementAndScanner();
        $this->testControllerPreviewAdminStoreAndViews();

        echo "✅ [OK] CmdbNumberingTemplatesTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    public function testMigrationFilesAndTransferOrder(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [
            $root . '/database/migrations/091_add_cmdb_numbering_templates.sql',
            $root . '/database/migrations/mysql/091_add_cmdb_numbering_templates.sql',
            $root . '/database/migrations/pgsql/091_add_cmdb_numbering_templates.sql',
            $root . '/database/migrations/sqlsrv/091_add_cmdb_numbering_templates.sql',
        ];

        $requiredTokens = [
            'ci_number_pattern',
            'ci_number_reset_period',
            'ci_number_allow_manual',
            'asset_tag_pattern',
            'asset_tag_reset_period',
            'asset_tag_counter_scope',
            'asset_tag_allow_manual',
            'asset_tag_auto_channels',
            'cmdb_number_sequences',
            'CI-SRV-{JJ}####',
            'CI-WS-{JJ}####',
            'CI-NET-{JJ}####',
            'CI-SW-{JJ}####',
            'CI-CLD-{JJ}####',
            'CI-DB-{JJ}####',
        ];

        foreach ($files as $file) {
            $this->assertTrue(file_exists($file), "Migration 091 existiert: {$file}");
            $sql = (string) file_get_contents($file);
            foreach ($requiredTokens as $token) {
                $this->assertTrue(str_contains($sql, $token), "Migration {$file} enthält '{$token}'");
            }
        }

        $ref = new ReflectionClass(DatabaseMigrationService::class);
        $transferOrder = $ref->getConstant('TRANSFER_ORDER');
        $this->assertTrue(is_array($transferOrder) && in_array('cmdb_number_sequences', $transferOrder, true), 'cmdb_number_sequences in TRANSFER_ORDER registriert');

        $routesPhp = (string) file_get_contents($root . '/app/Config/routes.php');
        $posPreview = strpos($routesPhp, '/cmdb/number-preview');
        $posWildcard = strpos($routesPhp, "\$router->get('/cmdb/{id}'");
        $this->assertTrue($posPreview !== false && $posWildcard !== false && $posPreview < $posWildcard, 'Route /cmdb/number-preview vor /cmdb/{id}');
    }

    public function testSequenceRepositoryMultiDbmsLockingAndAllowlist(): void
    {
        foreach (['mysql' => 'FOR UPDATE', 'pgsql' => 'FOR UPDATE', 'sqlsrv' => 'UPDLOCK, HOLDLOCK', 'sqlite' => 'LIMIT 1'] as $driver => $expectedFragment) {
            $capturedSql = [];
            $mockPdo = new class($driver, $capturedSql) extends PDO {
                public array $sqlLog = [];
                public function __construct(private string $drv, array &$ref) {}
                public function getAttribute(int $attribute): mixed
                {
                    if ($attribute === PDO::ATTR_DRIVER_NAME) {
                        return $this->drv;
                    }
                    return null;
                }
                public function prepare(string $query, array $options = []): PDOStatement|false
                {
                    $this->sqlLog[] = $query;
                    return new class extends PDOStatement {
                        public function __construct() {}
                        public function execute(?array $params = null): bool { return true; }
                        public function fetchColumn(int $column = 0): mixed { return 7; }
                    };
                }
            };

            $repo = new CmdbNumberSequenceRepository($mockPdo);
            $val = $repo->ensureAndLockLastNumber(CmdbNumberField::CI_NUMBER, 'server', '2026');
            $this->assertSame(7, $val, "Driver {$driver}: last_number aus Lock-Select");
            $this->assertTrue(str_contains($mockPdo->sqlLog[0], $expectedFragment), "Driver {$driver}: SQL enthält '{$expectedFragment}'");

            $repo->existsInConfigurationItems(CmdbNumberField::CI_NUMBER, 'CI-SRV-260001');
            $repo->existsInConfigurationItems(CmdbNumberField::ASSET_TAG, 'INV-26-00001');
            $this->assertTrue(str_contains($mockPdo->sqlLog[1], '`ci_number` = :val'), "Driver {$driver}: Allowlist ci_number");
            $this->assertTrue(str_contains($mockPdo->sqlLog[2], '`asset_tag` = :val'), "Driver {$driver}: Allowlist asset_tag");
        }
    }

    public function testPatternValidationAndFormatting(): void
    {
        $h = $this->createHarness('2026-06-15 10:00:00');
        $svc = $h['numberingService'];
        $clock = $h['clock'];

        $this->assertSame('CI-SRV-{JJ}####', $svc->validatePattern('CI-SRV-{JJ}####', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::YEARLY), 'Validierung CI-SRV-{JJ}####');
        $this->assertSame('CI-SRV-260001', $svc->formatNumber('CI-SRV-{JJ}####', 1, $clock->now(), CmdbNumberField::CI_NUMBER), 'Formatierung 1');
        $this->assertSame('CI-SRV-2610000', $svc->formatNumber('CI-SRV-{JJ}####', 10000, $clock->now(), CmdbNumberField::CI_NUMBER), 'Überlauf wächst sauber mit');
        $this->assertSame('INV-2026-06-15-007', $svc->formatNumber('INV-{JJJJ}-{MM}-{TT}-###', 7, $clock->now(), CmdbNumberField::ASSET_TAG), 'Datumsplatzhalter DE');
        $this->assertSame('INV-26-06-15-007', $svc->formatNumber('INV-{YY}-{MM}-{DD}-###', 7, $clock->now(), CmdbNumberField::ASSET_TAG), 'Datumsplatzhalter EN-Aliase');
        $this->assertSame(null, $svc->validatePattern('   ', CmdbNumberField::ASSET_TAG, CmdbNumberResetPeriod::NEVER), 'Leeres Muster liefert null');

        $invalidCases = [
            ['CI-SRV-{FOO}####', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::NEVER, 'Unbekannter Platzhalter'],
            ['CI-SRV-{JJ####', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::YEARLY, 'Ungeschlossene Klammer'],
            ['CI SRV-{JJ}####', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::YEARLY, 'Leerzeichen unzulässig'],
            ['CI-SRV-{JJ}', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::YEARLY, 'Fehlende #-Folge'],
            ['CI-##-{JJ}-##', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::YEARLY, 'Mehrere #-Folgen'],
            ['CI-###########', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::NEVER, 'Mehr als 10 #-Stellen'],
            ['CI-SRV-####', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::YEARLY, 'Jährlicher Reset ohne Jahres-Token'],
            ['CI-SRV-{MM}-####', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::MONTHLY, 'Monatlicher Reset ohne Jahres-Token'],
            ['CI-SRV-{JJ}-####', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::MONTHLY, 'Monatlicher Reset ohne Monats-Token'],
            ['CI-VERY-LONG-PREFIX-SERVER-PRODUCTION-{JJJJ}-####', CmdbNumberField::CI_NUMBER, CmdbNumberResetPeriod::YEARLY, 'Längenlimit 32 Zeichen überschritten'],
        ];

        foreach ($invalidCases as [$pattern, $field, $reset, $label]) {
            $threw = false;
            try {
                $svc->validatePattern($pattern, $field, $reset);
            } catch (ValidationException) {
                $threw = true;
            }
            $this->assertTrue($threw, "Validierung lehnt ab: {$label}");
        }
    }

    public function testSequentialGenerationResetAndCollisionSkip(): void
    {
        $h = $this->createHarness('2026-12-30 12:00:00');
        $cmdbService = $h['cmdbService'];
        $seqRepo = $h['sequenceRepo'];
        $cmdbRepo = $h['cmdbRepo'];
        $clock = $h['clock'];

        // 1. Sequentielle Vergabe (Server Seed: CI-SRV-{JJ}####, yearly)
        $ci1 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'app-srv-01', CiType::SERVER, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('CI-SRV-260001', $ci1->ciNumber, 'Erster Server erhält CI-SRV-260001');

        // 2. Manuelle Nummer belegt CI-SRV-260002, verändert Zähler (1) nicht
        $manualCi = $cmdbService->createCi(new CreateConfigurationItemDto('CI-SRV-260002', 'manual-srv', CiType::SERVER, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('CI-SRV-260002', $manualCi->ciNumber, 'Manuelle Nummer gespeichert');
        $this->assertSame(1, $seqRepo->findLastNumber(CmdbNumberField::CI_NUMBER, 'server', '2026'), 'Manuelle Eingabe verändert Zähler nicht');

        // Vorschau überspringt bereits manuell belegte 0002
        $preview = $cmdbService->getNumberPreviewForType(CiType::SERVER);
        $this->assertSame('CI-SRV-260003', $preview->ciNumberNext, 'Vorschau überspringt manuelle Kollision 0002');

        // 3. Nächste automatische Anlage überspringt 0002 und vergibt 0003
        $ci3 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'app-srv-03', CiType::SERVER, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('CI-SRV-260003', $ci3->ciNumber, 'Kollisions-Skip vergibt CI-SRV-260003');
        $this->assertSame(3, $seqRepo->findLastNumber(CmdbNumberField::CI_NUMBER, 'server', '2026'), 'Zähler steht nach Skip auf 3');

        // 4. Gelöschtes CI wird NICHT wiederverwendet
        $cmdbRepo->deleteById($ci3->id);
        $ci4 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'app-srv-04', CiType::SERVER, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('CI-SRV-260004', $ci4->ciNumber, 'Gelöschte Nummer 0003 wird nicht wiederverwendet');

        // 5. Jahreswechsel: Zähler startet 2027 bei 0001
        $clock->setNow(new DateTimeImmutable('2027-01-02 08:00:00'));
        $ci2027 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'app-srv-2027', CiType::SERVER, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('CI-SRV-270001', $ci2027->ciNumber, 'Jährlicher Reset startet 2027 wieder bei 0001');

        // 6. Monatlicher Reset testen
        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::WORKSTATION,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('WS-{JJ}{MM}-###', CmdbNumberResetPeriod::MONTHLY, true),
            assetTagRule: new CmdbNumberingRuleDto(),
        ), userId: 1);

        $wsJan = $cmdbService->createCi(new CreateConfigurationItemDto('', 'ws-jan', CiType::WORKSTATION, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('WS-2701-001', $wsJan->ciNumber, 'Monats-Schema Januar');

        $clock->setNow(new DateTimeImmutable('2027-02-01 09:00:00'));
        $wsFeb = $cmdbService->createCi(new CreateConfigurationItemDto('', 'ws-feb', CiType::WORKSTATION, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('WS-2702-001', $wsFeb->ciNumber, 'Monatlicher Reset startet im Februar bei 001');

        // 7. Fortlaufend (NEVER) zählt über Jahreswechsel weiter
        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::SOFTWARE,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('SW-####', CmdbNumberResetPeriod::NEVER, true),
            assetTagRule: new CmdbNumberingRuleDto(),
        ), userId: 1);
        $sw1 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'sw-1', CiType::SOFTWARE, CiStatus::OPERATIONAL), userId: 1);
        $clock->setNow(new DateTimeImmutable('2028-03-01 09:00:00'));
        $sw2 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'sw-2', CiType::SOFTWARE, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('SW-0001', $sw1->ciNumber, 'Fortlaufend #1');
        $this->assertSame('SW-0002', $sw2->ciNumber, 'Fortlaufend #2 über Jahreswechsel');
    }

    public function testManualOverrideAndLockEnforcement(): void
    {
        $h = $this->createHarness('2026-08-10 10:00:00');
        $cmdbService = $h['cmdbService'];

        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::SERVER,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('CI-SRV-{JJ}####', CmdbNumberResetPeriod::YEARLY, false),
            assetTagRule: new CmdbNumberingRuleDto('INV-SRV-{JJ}-####', CmdbNumberResetPeriod::YEARLY, true),
        ), userId: 1);

        $blocked = false;
        try {
            $cmdbService->createCi(new CreateConfigurationItemDto('CUSTOM-SRV-99', 'blocked-srv', CiType::SERVER, CiStatus::OPERATIONAL), userId: 1);
        } catch (ValidationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Serverseitige Sperre blockiert manuelle CI-Nummer');

        $created = $cmdbService->createCi(new CreateConfigurationItemDto(
            ciNumber: '',
            name:     'valid-srv',
            type:     CiType::SERVER,
            status:   CiStatus::OPERATIONAL,
            assetTag: 'LEGACY-TAG-99',
        ), userId: 1);
        $this->assertSame('CI-SRV-260001', $created->ciNumber, 'Gesperrte CI-Nummer automatisch erzeugt');
        $this->assertSame('LEGACY-TAG-99', $created->assetTag, 'Freie manuelle Inventarnummer akzeptiert');

        $created2 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'auto-both-srv', CiType::SERVER, CiStatus::OPERATIONAL), userId: 1);
        $this->assertSame('CI-SRV-260002', $created2->ciNumber, 'Zweite CI-Nummer automatisch');
        $this->assertSame('INV-SRV-26-0001', $created2->assetTag, 'Inventarnummer automatisch erzeugt (manuelle Eingabe zählte nicht mit)');
    }

    public function testSharedInventoryCounterCircleAndSync(): void
    {
        $h = $this->createHarness('2026-09-01 10:00:00');
        $cmdbService = $h['cmdbService'];

        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::SERVER,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('CI-SRV-{JJ}####', CmdbNumberResetPeriod::YEARLY, true),
            assetTagRule: new CmdbNumberingRuleDto('INV-{JJ}-#####', CmdbNumberResetPeriod::YEARLY, true, CmdbNumberCounterScope::SHARED, false),
        ), userId: 1);

        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::WORKSTATION,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('CI-WS-{JJ}####', CmdbNumberResetPeriod::YEARLY, true),
            assetTagRule: new CmdbNumberingRuleDto('INV-{JJ}-#####', CmdbNumberResetPeriod::YEARLY, true, CmdbNumberCounterScope::SHARED, false),
        ), userId: 1);

        $srv1 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'srv-1', CiType::SERVER, CiStatus::OPERATIONAL), 1);
        $ws1  = $cmdbService->createCi(new CreateConfigurationItemDto('', 'ws-1', CiType::WORKSTATION, CiStatus::OPERATIONAL), 1);
        $srv2 = $cmdbService->createCi(new CreateConfigurationItemDto('', 'srv-2', CiType::SERVER, CiStatus::OPERATIONAL), 1);

        $this->assertSame('INV-26-00001', $srv1->assetTag, 'Shared Inventar #1 (Server)');
        $this->assertSame('INV-26-00002', $ws1->assetTag, 'Shared Inventar #2 (Workstation teilt Zählerkreis)');
        $this->assertSame('INV-26-00003', $srv2->assetTag, 'Shared Inventar #3 (Server zählt fortlaufend weiter)');

        // Inkompatibler Reset-Wechsel auf MONTHLY wird blockiert, da Server kein {MM} im Muster hat
        $conflictRejected = false;
        try {
            $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
                ciType:       CiType::WORKSTATION,
                fields:       [],
                ciNumberRule: new CmdbNumberingRuleDto('CI-WS-{JJ}####', CmdbNumberResetPeriod::YEARLY, true),
                assetTagRule: new CmdbNumberingRuleDto('INV-{JJ}{MM}-#####', CmdbNumberResetPeriod::MONTHLY, true, CmdbNumberCounterScope::SHARED),
            ), userId: 1);
        } catch (ValidationException) {
            $conflictRejected = true;
        }
        $this->assertTrue($conflictRejected, 'Inkompatible Änderung des gemeinsamen Reset-Modus wird blockiert');

        // Kompatibler Wechsel auf NEVER synchronisiert Reset-Modus auf Server & Workstation
        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::WORKSTATION,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('CI-WS-{JJ}####', CmdbNumberResetPeriod::YEARLY, true),
            assetTagRule: new CmdbNumberingRuleDto('INV-{JJ}-#####', CmdbNumberResetPeriod::NEVER, true, CmdbNumberCounterScope::SHARED),
        ), userId: 1);

        $serverTpl = $cmdbService->getTypeTemplate(CiType::SERVER);
        $this->assertSame(CmdbNumberResetPeriod::NEVER, $serverTpl?->assetTagResetPeriod, 'Shared Reset-Modus zentral auf Server synchronisiert');
    }

    public function testAdminCounterOverrideAndAuditLog(): void
    {
        $h = $this->createHarness('2026-05-01 10:00:00');
        $cmdbService = $h['cmdbService'];
        $auditRepo = $h['auditRepo'];

        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::DATABASE,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('CI-DB-{JJ}####', CmdbNumberResetPeriod::YEARLY, true, CmdbNumberCounterScope::PER_TYPE, true, 500),
            assetTagRule: new CmdbNumberingRuleDto(),
        ), userId: 7);

        $dbCi = $cmdbService->createCi(new CreateConfigurationItemDto('', 'pg-prod-01', CiType::DATABASE, CiStatus::OPERATIONAL), 7);
        $this->assertSame('CI-DB-260500', $dbCi->ciNumber, 'Konfigurierter Startwert 500 greift sofort');

        $tplLogs = array_values(array_filter($auditRepo->records, static fn(RecordAuditLogDto $d): bool => $d->entityType === 'cmdb_type_template'));
        $this->assertTrue(count($tplLogs) >= 1, 'Audit-Log-Eintrag für CMDB-Vorlage vorhanden');
        $lastTplLog = end($tplLogs);
        $this->assertSame(499, $lastTplLog->newValues['ci_last_number'] ?? null, 'Audit-Log dokumentiert gesetzten Zählerstand (499 -> nächster 500)');
    }

    public function testEditKeepsExistingNumbersAndGeneratesEmptyAssetTagOnSave(): void
    {
        $h = $this->createHarness('2026-07-01 10:00:00');
        $cmdbService = $h['cmdbService'];
        $seqRepo = $h['sequenceRepo'];

        $net = $cmdbService->createCi(new CreateConfigurationItemDto('', 'core-sw-01', CiType::NETWORK, CiStatus::OPERATIONAL), 1);
        $this->assertSame('CI-NET-260001', $net->ciNumber, 'Netzwerk-CI angelegt');
        $this->assertSame(null, $net->assetTag, 'Noch keine Inventarnummer');

        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::NETWORK,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('CI-NET-{JJ}####', CmdbNumberResetPeriod::YEARLY, true),
            assetTagRule: new CmdbNumberingRuleDto('INV-NET-{JJ}-###', CmdbNumberResetPeriod::YEARLY, true),
        ), userId: 1);

        // 1. Bearbeiten ohne Opt-in verbrennt keinen Zähler
        $updated1 = $cmdbService->updateCi(new UpdateConfigurationItemDto(
            id:               $net->id,
            ciNumber:         $net->ciNumber,
            name:             'core-sw-01-renamed',
            type:             CiType::NETWORK,
            status:           CiStatus::OPERATIONAL,
            generateAssetTag: false,
        ), userId: 1);
        $this->assertSame('CI-NET-260001', $updated1->ciNumber, 'CI-Nummer bleibt beim Bearbeiten unverändert');
        $this->assertSame(null, $updated1->assetTag, 'Inventarnummer bleibt leer ohne Opt-in');
        $this->assertSame(0, $seqRepo->findLastNumber(CmdbNumberField::ASSET_TAG, 'network', '2026'), 'Kein Zähler verbrannt');

        // 2. Bearbeiten mit generateAssetTag = true erzeugt Inventarnummer atomar beim Speichern
        $updated2 = $cmdbService->updateCi(new UpdateConfigurationItemDto(
            id:               $net->id,
            ciNumber:         $net->ciNumber,
            name:             'core-sw-01-renamed',
            type:             CiType::NETWORK,
            status:           CiStatus::OPERATIONAL,
            generateAssetTag: true,
        ), userId: 1);
        $this->assertSame('INV-NET-26-001', $updated2->assetTag, 'Leere Inventarnummer beim Speichern nachgeneriert');

        // 3. Typwechsel auf SERVER belässt bestehende Nummern unverändert
        $updated3 = $cmdbService->updateCi(new UpdateConfigurationItemDto(
            id:               $net->id,
            ciNumber:         $updated2->ciNumber,
            name:             'core-sw-01-now-server',
            type:             CiType::SERVER,
            status:           CiStatus::OPERATIONAL,
            assetTag:         $updated2->assetTag,
            generateAssetTag: true,
        ), userId: 1);
        $this->assertSame('CI-NET-260001', $updated3->ciNumber, 'CI-Nummer bleibt bei Typwechsel stabil');
        $this->assertSame('INV-NET-26-001', $updated3->assetTag, 'Vorhandene Inventarnummer wird nicht überschrieben');
    }

    public function testAutomatedChannelsCsvDiscoveryProcurementAndScanner(): void
    {
        $h = $this->createHarness('2026-11-15 10:00:00');
        $cmdbService = $h['cmdbService'];
        $numberingService = $h['numberingService'];
        $cmdbRepo = $h['cmdbRepo'];
        $auditRepo = $h['auditRepo'];
        $auditLogger = $h['auditLogger'];
        $clock = $h['clock'];
        $pdo = $h['pdo'];

        // Server: autoOnAutomatedChannels = false
        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::SERVER,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('CI-SRV-{JJ}####', CmdbNumberResetPeriod::YEARLY, true),
            assetTagRule: new CmdbNumberingRuleDto('INV-SRV-{JJ}-####', CmdbNumberResetPeriod::YEARLY, true, CmdbNumberCounterScope::PER_TYPE, false),
        ), userId: 1);

        // Workstation: autoOnAutomatedChannels = true
        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::WORKSTATION,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto('CI-WS-{JJ}####', CmdbNumberResetPeriod::YEARLY, true),
            assetTagRule: new CmdbNumberingRuleDto('INV-WS-{JJ}-####', CmdbNumberResetPeriod::YEARLY, true, CmdbNumberCounterScope::PER_TYPE, true),
        ), userId: 1);

        // 1. CSV-Import (CmdbImportExportHandler)
        $importHandler = new CmdbImportExportHandler($pdo, $auditRepo, $clock, $numberingService);
        $impSrvId = $importHandler->executeInsert('configuration_item', ['name' => 'csv-srv-01', 'type' => 'server'], 1);
        $impSrv = $cmdbRepo->findById($impSrvId);
        $this->assertSame('CI-SRV-260001', $impSrv?->ciNumber, 'CSV-Import nutzt Server-CI-Schema');
        $this->assertSame(null, $impSrv?->assetTag, 'CSV-Import vergibt keine Inventarnummer wenn auto_channels=false');

        $impWsId = $importHandler->executeInsert('configuration_item', ['name' => 'csv-ws-01', 'type' => 'workstation'], 1);
        $impWs = $cmdbRepo->findById($impWsId);
        $this->assertSame('CI-WS-260001', $impWs?->ciNumber, 'CSV-Import nutzt Workstation-CI-Schema');
        $this->assertSame('INV-WS-26-0001', $impWs?->assetTag, 'CSV-Import vergibt Inventarnummer wenn auto_channels=true');

        // Explizit gelieferte CSV-Nummern bleiben erhalten
        $impExplicitId = $importHandler->executeInsert('configuration_item', [
            'name'      => 'csv-explicit',
            'type'      => 'workstation',
            'ci_number' => 'CUSTOM-CSV-1',
            'asset_tag' => 'TAG-CSV-1',
        ], 1);
        $impExplicit = $cmdbRepo->findById($impExplicitId);
        $this->assertSame('CUSTOM-CSV-1', $impExplicit?->ciNumber, 'CSV behält gelieferte CI-Nummer');
        $this->assertSame('TAG-CSV-1', $impExplicit?->assetTag, 'CSV behält gelieferte Inventarnummer');

        // 2. CMDB Discovery-API (CmdbDiscoveryService)
        $apiKeyRepo = new CmdbApiKeyRepository($pdo);
        $discoverySvc = new CmdbDiscoveryService($pdo, $cmdbRepo, $apiKeyRepo, $auditLogger, $clock, null, $numberingService);
        $discRes = $discoverySvc->ingest([
            'name'          => 'disc-ws-01',
            'type'          => 'workstation',
            'serial_number' => 'SN-DISC-001',
        ]);
        $this->assertSame(1, $discRes['created'], 'Discovery erstellt 1 CI');
        $this->assertSame('CI-WS-260002', $discRes['items'][0]['ci_number'], 'Discovery zählt Workstation-CI-Schema fortlaufend hoch');
        $discCi = $cmdbRepo->findById((int) $discRes['items'][0]['ci_id']);
        $this->assertSame('INV-WS-26-0002', $discCi?->assetTag, 'Discovery vergibt Inventarnummer bei auto_channels=true');

        // 3. Schwachstellen-Scanner Auto-Discovery (VulnerabilityAssetMatcherService)
        $scannerRepo = new VulnerabilityScannerRepository($pdo);
        $vulnFindingRepo = new VulnerabilityFindingRepository($pdo);
        $dummyVulnSvc = (new ReflectionClass(VulnerabilityService::class))->newInstanceWithoutConstructor();
        $matcherSvc = new VulnerabilityAssetMatcherService($pdo, $cmdbRepo, $scannerRepo, $vulnFindingRepo, $dummyVulnSvc, $auditLogger, $clock, null, $numberingService);

        $connector = VulnerabilityScannerConnector::fromDatabaseRow([
            'id'                        => 1,
            'name'                      => 'TestScanner',
            'provider_type'             => ScannerProviderType::OPENVAS->value,
            'integration_mode'          => ScannerIntegrationMode::PUSH->value,
            'default_service_center_id' => 1,
            'auto_create_ci'            => 1,
            'is_active'                 => 1,
        ]);
        $hostDto = new NormalizedScannerHostDto(
            externalHostId: 'host-99',
            hostname:       'scanner-srv-01',
            ipAddress:      '10.20.30.40',
        );
        $matchRes = $matcherSvc->matchOrQueueHost($connector, $hostDto, dryRun: false, actorUserId: 1);
        $this->assertSame('auto_created_ci', $matchRes['match_stage'], 'Scanner legt neues CI an');
        $this->assertSame('CI-SRV-260002', $matchRes['ci']?->ciNumber, 'Scanner nutzt Server-Vorlagen-Schema fortlaufend');
        $this->assertSame(null, $matchRes['ci']?->assetTag, 'Scanner lässt Inventarnummer leer bei auto_channels=false');

        // 4. Anwendungsbeschaffung (AppProcurementService) nutzt CmdbNumberingService & externer Sync bleibt unverändert
        $procSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/AppProcurementService.php');
        $extSrc  = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/ExternalCmdbSyncService.php');
        $this->assertTrue(str_contains($procSrc, 'new CmdbNumberingService('), 'AppProcurementService nutzt CmdbNumberingService');
        $this->assertTrue(!str_contains($extSrc, 'CmdbNumberingService'), 'ExternalCmdbSyncService bleibt unverändert (EXT-Schema)');

        // 5. Fallback wenn Typ kein CI-Nummer-Schema mehr hat
        $cmdbService->saveTypeTemplateWithNumbering(new SaveCmdbTypeTemplateDto(
            ciType:       CiType::CLOUD_SERVICE,
            fields:       [],
            ciNumberRule: new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::NEVER, true),
            assetTagRule: new CmdbNumberingRuleDto(),
        ), userId: 1);
        $discFallback = $discoverySvc->ingest([
            'name'          => 'cloud-fallback-01',
            'type'          => 'cloud_service',
            'serial_number' => 'SN-CLD-001',
        ]);
        $this->assertTrue(str_starts_with((string) $discFallback['items'][0]['ci_number'], 'CI-CLOUD-'), 'Discovery nutzt Fallback wenn Typ kein Schema hat');
    }

    public function testControllerPreviewAdminStoreAndViews(): void
    {
        $h = $this->createHarness('2026-04-12 09:00:00');
        $cmdbService = $h['cmdbService'];
        $clock = $h['clock'];

        // 1. GET /cmdb/number-preview (gültig & ungültig)
        $cmdbCtrl = new CmdbController($cmdbService);
        $jsonOut = null;
        Response::$jsonHandler = function (array $payload, int $status) use (&$jsonOut): never {
            $jsonOut = ['status' => $status, 'payload' => $payload];
            throw new RuntimeException('EXIT_JSON');
        };
        try {
            $_GET['type'] = 'server';
            $cmdbCtrl->numberPreview(new Request());
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_JSON') {
                throw $e;
            }
        } finally {
            Response::$jsonHandler = null;
            unset($_GET['type']);
        }
        $this->assertNotNull($jsonOut, 'numberPreview liefert JSON');
        $this->assertSame(200, $jsonOut['status'], 'HTTP 200 für gültigen Typ');
        $this->assertSame('CI-SRV-260001', $jsonOut['payload']['data']['ci_number_next'] ?? null, 'Vorschau liefert CI-SRV-260001');

        // Ungültiger Typ -> HTTP 400
        $errOut = null;
        Response::$jsonHandler = function (array $payload, int $status) use (&$errOut): never {
            $errOut = ['status' => $status, 'payload' => $payload];
            throw new RuntimeException('EXIT_JSON');
        };
        try {
            $_GET['type'] = 'invalid_type';
            $cmdbCtrl->numberPreview(new Request());
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_JSON') {
                throw $e;
            }
        } finally {
            Response::$jsonHandler = null;
            unset($_GET['type']);
        }
        $this->assertSame(400, $errOut['status'] ?? 0, 'HTTP 400 bei ungültigem CI-Typ');

        // 2. Admin CmdbTemplateController::update mit Nummernkreisen
        $tplCtrl = new CmdbTemplateController($cmdbService);
        $redirectUrl = null;
        Response::$redirectHandler = function (string $url, int $statusCode = 302) use (&$redirectUrl): never {
            $redirectUrl = $url;
            throw new RuntimeException('EXIT_REDIRECT');
        };
        try {
            $_POST = [
                'numbering_section_present' => '1',
                'form_schema_json'          => '[]',
                'ci_number_pattern'         => 'SRV-{JJJJ}-####',
                'ci_number_reset_period'    => 'yearly',
                'ci_number_allow_manual'    => '0',
                'ci_number_next_counter'    => '42',
                'asset_tag_pattern'         => 'INV-{JJ}-#####',
                'asset_tag_reset_period'    => 'yearly',
                'asset_tag_counter_scope'   => 'shared',
                'asset_tag_allow_manual'    => '1',
                'asset_tag_auto_channels'   => '1',
                'asset_tag_next_counter'    => '100',
            ];
            $tplCtrl->update(new Request(), 'server');
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_REDIRECT') {
                throw $e;
            }
        } finally {
            Response::$redirectHandler = null;
            $_POST = [];
        }

        $this->assertSame('/admin/cmdb/templates', $redirectUrl, 'Admin-Speicherung leitet auf Übersicht um');
        $updatedTpl = $cmdbService->getTypeTemplate(CiType::SERVER);
        $this->assertSame('SRV-{JJJJ}-####', $updatedTpl?->ciNumberPattern, 'Admin-Controller speichert CI-Muster');
        $this->assertSame(false, $updatedTpl?->ciNumberAllowManual, 'Admin-Controller speichert Sperre');
        $this->assertSame(CmdbNumberCounterScope::SHARED, $updatedTpl?->assetTagCounterScope, 'Admin-Controller speichert Shared-Scope');
        $this->assertSame(true, $updatedTpl?->assetTagAutoChannels, 'Admin-Controller speichert Auto-Channels');

        $previewAfter = $cmdbService->getNumberPreviewForType(CiType::SERVER);
        $this->assertSame('SRV-2026-0042', $previewAfter->ciNumberNext, 'Vorschau reflektiert neuen Startwert 42');
        $this->assertSame('INV-26-00100', $previewAfter->assetTagNext, 'Vorschau reflektiert Shared-Startwert 100');

        // 3. Views prüfen: index.php (Typ vor CI-Nummer), edit.php (On-Save-Checkbox), admin/cmdb_templates/index & form
        $indexHtml = $this->renderView('cmdb/index', [
            'cis'                   => [],
            'selectedType'          => '',
            'selectedStatus'        => '',
            'search'                => '',
            'ciTypes'               => CiType::cases(),
            'ciStatuses'            => CiStatus::cases(),
            'accessControlStatuses' => CiAccessControlStatus::cases(),
            'positions'             => [],
            'typeTemplates'         => $cmdbService->getAllTypeTemplates(),
            'numberPreviews'        => $cmdbService->getAllNumberPreviews(),
        ]);
        $posType = strpos($indexHtml, 'id="type"');
        $posCiNum = strpos($indexHtml, 'id="ci_number"');
        $this->assertTrue($posType !== false && $posCiNum !== false && $posType < $posCiNum, 'Create-Modal platziert Gerätetyp vor CI-Nummer');
        $this->assertStringContains('data-number-previews=', $indexHtml, 'Create-Modal bettet Vorschau-Daten ein');

        $ciWithoutTag = new ConfigurationItem(
            id: 5,
            ciNumber: 'SRV-2026-0042',
            name: 'test-srv',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            ownerName: null,
            location: null,
            ipAddress: null,
            attributes: null,
            createdAt: $clock->now(),
            updatedAt: $clock->now(),
            assetTag: null,
        );
        $editHtml = $this->renderView('cmdb/edit', [
            'ci'                    => $ciWithoutTag,
            'ciTypes'               => CiType::cases(),
            'ciStatuses'            => CiStatus::cases(),
            'accessControlStatuses' => CiAccessControlStatus::cases(),
            'positions'             => [],
            'typeTemplates'         => $cmdbService->getAllTypeTemplates(),
            'numberPreviews'        => $cmdbService->getAllNumberPreviews(),
        ]);
        $this->assertStringContains('name="generate_asset_tag"', $editHtml, 'Bearbeiten-Formular bietet On-Save-Nachgenerierung bei leerer Inventarnummer');
        $this->assertStringContains('INV-26-00100', $editHtml, 'Bearbeiten-Formular zeigt Vorschau der Inventarnummer');

        $adminIndexHtml = $this->renderView('admin/cmdb_templates/index', [
            'templates'      => $cmdbService->getAllTypeTemplates(),
            'numberPreviews' => $cmdbService->getAllNumberPreviews(),
            'ciTypes'        => CiType::cases(),
        ]);
        $this->assertStringContains('SRV-{JJJJ}-####', $adminIndexHtml, 'Admin-Übersicht zeigt konfiguriertes CI-Schema');
        $this->assertStringContains('INV-{JJ}-#####', $adminIndexHtml, 'Admin-Übersicht zeigt konfiguriertes Inventar-Schema');
    }

    private function renderView(string $template, array $data): string
    {
        $html = '';
        Response::$htmlHandler = function (string $content, int $status) use (&$html): never {
            $html = $content;
            throw new RuntimeException('EXIT_HTML');
        };
        try {
            View::render($template, $data, null);
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_HTML') {
                throw $e;
            }
        } finally {
            Response::$htmlHandler = null;
        }
        return $html;
    }

    /**
     * @return array<string, mixed>
     */
    private function createHarness(string $initialTime): array
    {
        $clock = new class(new DateTimeImmutable($initialTime)) implements ClockInterface {
            public function __construct(private DateTimeImmutable $current) {}
            public function now(): DateTimeImmutable { return $this->current; }
            public function setNow(DateTimeImmutable $next): void { $this->current = $next; }
        };

        $store = new \stdClass();
        $store->cis = [];
        $store->nextCiId = 1;
        $store->sequences = [];

        $pdo = new class($store, $clock) extends PDO {
            private bool $inTx = false;
            public int $lastInsertIdVal = 0;

            public function __construct(
                private \stdClass $store,
                private ClockInterface $clock,
            ) {}

            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
            public function lastInsertId(?string $name = null): string|false { return (string) $this->lastInsertIdVal; }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $store = $this->store;
                $clock = $this->clock;
                $pdoRef = $this;
                return new class($query, $store, $clock, $pdoRef) extends PDOStatement {
                    public function __construct(
                        private string $sql,
                        private \stdClass $store,
                        private ClockInterface $clock,
                        private PDO $pdoRef,
                    ) {}
                    public function execute(?array $params = null): bool
                    {
                        $params = $params ?? [];
                        if (stripos($this->sql, 'INSERT INTO') !== false && stripos($this->sql, 'configuration_items') !== false) {
                            $id = $this->store->nextCiId++;
                            $ciNum = (string) ($params[':ci_number'] ?? $params[':num'] ?? $params[':ci_num'] ?? '');
                            $assetTag = $params[':asset_tag'] ?? $params[':tag'] ?? null;
                            $name = (string) ($params[':name'] ?? '');
                            $type = CiType::tryFrom((string) ($params[':type'] ?? 'server')) ?? CiType::SERVER;
                            $status = CiStatus::tryFrom((string) ($params[':status'] ?? 'operational')) ?? CiStatus::OPERATIONAL;
                            $ip = $params[':ip_address'] ?? $params[':ip'] ?? null;
                            $loc = $params[':location'] ?? null;
                            $attrsRaw = $params[':attributes'] ?? $params[':attrs'] ?? null;
                            $attrs = is_string($attrsRaw) ? json_decode($attrsRaw, true) : (is_array($attrsRaw) ? $attrsRaw : null);
                            $now = $this->clock->now();

                            $this->store->cis[$id] = new ConfigurationItem(
                                id:        $id,
                                ciNumber:  $ciNum,
                                name:      $name,
                                type:      $type,
                                status:    $status,
                                ownerId:   isset($params[':owner_id']) ? (int) $params[':owner_id'] : null,
                                ownerName: null,
                                location:  $loc !== null ? (string) $loc : null,
                                ipAddress: $ip !== null ? (string) $ip : null,
                                attributes: is_array($attrs) ? $attrs : null,
                                createdAt: $now,
                                updatedAt: $now,
                                assetTag:  $assetTag !== null && trim((string) $assetTag) !== '' ? trim((string) $assetTag) : null,
                            );
                            $this->pdoRef->lastInsertIdVal = $id;
                        }
                        return true;
                    }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                    public function fetchColumn(int $column = 0): mixed { return false; }
                };
            }
        };

        $cmdbRepo = new class($pdo, $store, $clock) extends CmdbRepository {
            public function __construct(
                PDO $p,
                private \stdClass $store,
                private ClockInterface $clock,
            ) {
                parent::__construct($p);
            }

            public function findById(int $id): ?ConfigurationItem
            {
                return $this->store->cis[$id] ?? null;
            }

            public function findByCiNumber(string $ciNumber): ?ConfigurationItem
            {
                foreach ($this->store->cis as $ci) {
                    if ($ci->ciNumber === $ciNumber) {
                        return $ci;
                    }
                }
                return null;
            }

            public function findByAssetTag(string $assetTag): ?ConfigurationItem
            {
                foreach ($this->store->cis as $ci) {
                    if ($ci->assetTag === $assetTag) {
                        return $ci;
                    }
                }
                return null;
            }

            public function findBySerialNumber(string $serialNumber): ?ConfigurationItem { return null; }
            public function findByMacAddress(string $macAddress): ?ConfigurationItem { return null; }
            public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array
            {
                return array_values($this->store->cis);
            }

            public function insertCi(
                string $ciNumber,
                string $name,
                CiType|CustomCiType $type,
                CiStatus $status,
                ?int $ownerId,
                ?string $location,
                ?string $ipAddress,
                ?array $attributes,
                ?string $assetTag = null,
                ?string $barcodeData = null,
                ?string $discoverySource = null,
                ?DateTimeImmutable $lastDiscoverySyncAt = null
            ): int {
                $id = $this->store->nextCiId++;
                $now = $this->clock->now();
                $this->store->cis[$id] = new ConfigurationItem(
                    id:                  $id,
                    ciNumber:            $ciNumber,
                    name:                $name,
                    type:                $type,
                    status:              $status,
                    ownerId:             $ownerId,
                    ownerName:           null,
                    location:            $location,
                    ipAddress:           $ipAddress,
                    attributes:          $attributes,
                    createdAt:           $now,
                    updatedAt:           $now,
                    assetTag:            $assetTag,
                    barcodeData:         $barcodeData,
                    lastDiscoverySyncAt: $lastDiscoverySyncAt,
                    discoverySource:     $discoverySource,
                );
                return $id;
            }

            public function updateCi(UpdateConfigurationItemDto $dto): void
            {
                $old = $this->store->cis[$dto->id] ?? null;
                if ($old === null) {
                    return;
                }
                $this->store->cis[$dto->id] = new ConfigurationItem(
                    id:                  $dto->id,
                    ciNumber:            $dto->ciNumber,
                    name:                $dto->name,
                    type:                $dto->type,
                    status:              $dto->status,
                    ownerId:             $dto->ownerId,
                    ownerName:           $old->ownerName,
                    location:            $dto->location,
                    ipAddress:           $dto->ipAddress,
                    attributes:          $dto->attributes,
                    createdAt:           $old->createdAt,
                    updatedAt:           $this->clock->now(),
                    assetTag:            $dto->assetTag,
                    barcodeData:         $dto->barcodeData,
                );
            }

            public function deleteById(int $id): void
            {
                unset($this->store->cis[$id]);
            }
        };

        $tplRepo = new class($pdo) extends CmdbTypeTemplateRepository {
            /** @var array<string, CmdbTypeTemplate> */
            public array $templates = [];
            private int $nextId = 1;

            public function __construct(PDO $p)
            {
                parent::__construct($p);
                $defaults = [
                    CiType::SERVER->value        => 'CI-SRV-{JJ}####',
                    CiType::WORKSTATION->value   => 'CI-WS-{JJ}####',
                    CiType::NETWORK->value       => 'CI-NET-{JJ}####',
                    CiType::SOFTWARE->value      => 'CI-SW-{JJ}####',
                    CiType::CLOUD_SERVICE->value => 'CI-CLD-{JJ}####',
                    CiType::DATABASE->value      => 'CI-DB-{JJ}####',
                ];
                foreach ($defaults as $typeVal => $pat) {
                    $this->templates[$typeVal] = new CmdbTypeTemplate(
                        id:                  $this->nextId++,
                        ciType:              CiType::from($typeVal),
                        fields:              [],
                        ciNumberPattern:     $pat,
                        ciNumberResetPeriod: CmdbNumberResetPeriod::YEARLY,
                        ciNumberAllowManual: true,
                    );
                }
            }

            public function findAll(): array { return $this->templates; }
            public function findByType(CiType|CustomCiType|string $type): ?CmdbTypeTemplate {
                $key = is_string($type) ? strtolower(trim($type)) : $type->value;
                return $this->templates[$key] ?? null;
            }

            public function syncSharedAssetTagResetPeriod(CmdbNumberResetPeriod $resetPeriod): void
            {
                foreach ($this->templates as $k => $tpl) {
                    if ($tpl->assetTagCounterScope === CmdbNumberCounterScope::SHARED) {
                        $this->templates[$k] = new CmdbTypeTemplate(
                            id:                   $tpl->id,
                            ciType:               $tpl->ciType,
                            fields:               $tpl->fields,
                            createdAt:            $tpl->createdAt,
                            updatedAt:            $tpl->updatedAt,
                            ciNumberPattern:      $tpl->ciNumberPattern,
                            ciNumberResetPeriod:  $tpl->ciNumberResetPeriod,
                            ciNumberAllowManual:  $tpl->ciNumberAllowManual,
                            assetTagPattern:      $tpl->assetTagPattern,
                            assetTagResetPeriod:  $resetPeriod,
                            assetTagCounterScope: $tpl->assetTagCounterScope,
                            assetTagAllowManual:  $tpl->assetTagAllowManual,
                            assetTagAutoChannels: $tpl->assetTagAutoChannels,
                        );
                    }
                }
            }

            public function upsertWithNumbering(
                CiType|CustomCiType $type,
                array $fields,
                ?CmdbNumberingRuleDto $ciNumberRule = null,
                ?CmdbNumberingRuleDto $assetTagRule = null,
                ?string $label = null,
                ?string $icon = null,
                ?bool $isSystem = null,
                ?bool $supportsPersonalAssignment = null,
            ): CmdbTypeTemplate {
                $existing = $this->templates[$type->value] ?? null;
                $normalized = [];
                foreach ($fields as $f) {
                    $normalized[] = $f instanceof CustomFieldDefinitionDto ? $f : CustomFieldDefinitionDto::fromArray((array) $f);
                }
                $ciRule = $ciNumberRule ?? $existing?->ciNumberRule() ?? new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::YEARLY, true);
                $assetRule = $assetTagRule ?? $existing?->assetTagRule() ?? new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::NEVER, true);

                $tpl = new CmdbTypeTemplate(
                    id:                   $existing?->id ?? $this->nextId++,
                    ciType:               $type,
                    fields:               $normalized,
                    ciNumberPattern:      $ciRule->hasPattern() ? trim((string) $ciRule->pattern) : null,
                    ciNumberResetPeriod:  $ciRule->resetPeriod,
                    ciNumberAllowManual:  $ciRule->allowManual,
                    assetTagPattern:      $assetRule->hasPattern() ? trim((string) $assetRule->pattern) : null,
                    assetTagResetPeriod:  $assetRule->resetPeriod,
                    assetTagCounterScope: $assetRule->counterScope,
                    assetTagAllowManual:  $assetRule->allowManual,
                    assetTagAutoChannels: $assetRule->autoOnAutomatedChannels,
                );
                $this->templates[$type->value] = $tpl;
                return $tpl;
            }
        };

        $sequenceRepo = new class($pdo, $store) extends CmdbNumberSequenceRepository {
            public function __construct(PDO $p, private \stdClass $store) { parent::__construct($p); }
            private function key(CmdbNumberField $f, string $sk, string $pk): string { return $f->value . '|' . $sk . '|' . $pk; }
            public function findLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey): int
            {
                return (int) ($this->store->sequences[$this->key($field, $scopeKey, $periodKey)] ?? 0);
            }
            public function ensureAndLockLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey): int
            {
                $k = $this->key($field, $scopeKey, $periodKey);
                if (!isset($this->store->sequences[$k])) {
                    $this->store->sequences[$k] = 0;
                }
                return (int) $this->store->sequences[$k];
            }
            public function saveLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey, int $lastNumber): void
            {
                $this->store->sequences[$this->key($field, $scopeKey, $periodKey)] = max(0, $lastNumber);
            }
            public function existsInConfigurationItems(CmdbNumberField $field, string $value): bool
            {
                foreach ($this->store->cis as $ci) {
                    if ($field === CmdbNumberField::CI_NUMBER && $ci->ciNumber === $value) {
                        return true;
                    }
                    if ($field === CmdbNumberField::ASSET_TAG && $ci->assetTag === $value) {
                        return true;
                    }
                }
                return false;
            }
        };

        $auditRepo = new class extends AuditLogRepository {
            /** @var list<RecordAuditLogDto> */
            public array $records = [];
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int
            {
                $this->records[] = $dto;
                return count($this->records);
            }
        };

        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $numberingService = new CmdbNumberingService($pdo, $clock, $tplRepo, $sequenceRepo);
        $cmdbService = new CmdbService($pdo, $cmdbRepo, $auditLogger, $clock, $tplRepo, null, null, $numberingService);

        return [
            'pdo'              => $pdo,
            'clock'            => $clock,
            'cmdbRepo'         => $cmdbRepo,
            'tplRepo'          => $tplRepo,
            'sequenceRepo'     => $sequenceRepo,
            'auditRepo'        => $auditRepo,
            'auditLogger'      => $auditLogger,
            'numberingService' => $numberingService,
            'cmdbService'      => $cmdbService,
        ];
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: " . var_export($expected, true) . ", Erhalten: " . var_export($actual, true) . ")");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: true)");
        }
    }

    private function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: not null)");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Suche '{$needle}')");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new CmdbNumberingTemplatesTest())->runAll();
}
