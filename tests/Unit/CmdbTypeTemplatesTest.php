<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\CmdbTemplateController;
use App\Controllers\CmdbController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Session;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateConfigurationItemDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CustomFieldType;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\CmdbTypeTemplate;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Services\AuditLoggerService;
use App\Services\CmdbService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

final class CmdbTypeTemplatesTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_save_path('/tmp');
            @Session::start();
        }

        echo "⏳ Starte Tests für CMDB Typ-Vorlagen & Attribut-Verwaltung...\n";

        $this->testMigrationFilesIntegrity();
        $this->testCmdbTypeTemplateModel();
        $this->testCmdbTypeTemplateRepositoryWithMockPdo();
        $this->testCmdbServiceSaveTypeTemplate();
        $this->testCmdbServicePrepareAttributesStructured();
        $this->testCmdbServicePrepareAttributesRequiredFailure();
        $this->testCmdbServicePrepareAttributesMergedWithExtraJson();
        $this->testViewRenderTemplateVariableDoesNotGetOverwritten();
        $this->testCmdbTemplateControllerCreateAndStore();

        echo "✅ [OK] CmdbTypeTemplatesTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    public function testMigrationFilesIntegrity(): void
    {
        $baseDir = dirname(__DIR__, 2);

        $files = [
            $baseDir . '/database/migrations/033_create_cmdb_type_templates.sql',
            $baseDir . '/database/migrations/mysql/033_create_cmdb_type_templates.sql',
            $baseDir . '/database/migrations/pgsql/033_create_cmdb_type_templates.sql',
            $baseDir . '/database/migrations/sqlsrv/033_create_cmdb_type_templates.sql',
        ];

        foreach ($files as $file) {
            $this->assertTrue(file_exists($file), "Migrationsdatei existiert: {$file}");
            $sql = (string) file_get_contents($file);
            $this->assertTrue(str_contains($sql, 'cmdb_type_templates'), "Enthält Tabelle cmdb_type_templates in {$file}");
            $this->assertTrue(str_contains($sql, 'ci_type'), "Enthält Spalte ci_type in {$file}");
            $this->assertTrue(str_contains($sql, 'schema_definition'), "Enthält Spalte schema_definition in {$file}");

            foreach (CiType::cases() as $type) {
                $this->assertTrue(str_contains($sql, "'{$type->value}'"), "Seed für CI-Typ {$type->value} in {$file}");
            }
        }
    }

    public function testCmdbTypeTemplateModel(): void
    {
        $now = new DateTimeImmutable('2026-10-25 10:00:00');
        $row = [
            'id'                => 1,
            'ci_type'           => 'server',
            'schema_definition' => json_encode([
                [
                    'key'         => 'os',
                    'label'       => 'Betriebssystem',
                    'type'        => 'text',
                    'required'    => true,
                    'placeholder' => 'z.B. Ubuntu 24.04',
                ],
                [
                    'key'         => 'cpu_cores',
                    'label'       => 'CPU-Kerne',
                    'type'        => 'number',
                    'required'    => false,
                    'placeholder' => '16',
                ],
                [
                    'key'         => 'is_virtual',
                    'label'       => 'Virtuelle Maschine (VM)',
                    'type'        => 'checkbox',
                    'required'    => false,
                ],
            ]),
            'created_at'        => '2026-10-25 10:00:00',
            'updated_at'        => '2026-10-25 10:00:00',
        ];

        $model = CmdbTypeTemplate::fromDatabaseRow($row);

        $this->assertSame(1, $model->id, 'Model ID');
        $this->assertSame(CiType::SERVER, $model->ciType, 'Model CI-Typ');
        $this->assertSame(3, count($model->fields), 'Feldanzahl');
        $this->assertSame('os', $model->fields[0]->key, 'Erstes Feld Key');
        $this->assertSame('Betriebssystem', $model->fields[0]->label, 'Erstes Feld Label');
        $this->assertSame(CustomFieldType::TEXT, $model->fields[0]->type, 'Erstes Feld Type');
        $this->assertTrue($model->fields[0]->required, 'Erstes Feld Required');
        $this->assertSame(CustomFieldType::NUMBER, $model->fields[1]->type, 'Zweites Feld Type');
        $this->assertSame(CustomFieldType::CHECKBOX, $model->fields[2]->type, 'Drittes Feld Type');

        $map = $model->getFieldsMappedByKey();
        $this->assertTrue(isset($map['os']), 'Map enthält os');
        $this->assertTrue(isset($map['cpu_cores']), 'Map enthält cpu_cores');
        $this->assertTrue(isset($map['is_virtual']), 'Map enthält is_virtual');

        $schemaArray = $model->toSchemaArray();
        $this->assertSame(3, count($schemaArray), 'toSchemaArray count');
        $this->assertSame('os', $schemaArray[0]['key'], 'toSchemaArray key');
    }

    public function testCmdbTypeTemplateRepositoryWithMockPdo(): void
    {
        $mockStmt = new class extends PDOStatement {
            public array $data = [];
            private int $idx = 0;
            public function __construct() {}
            public function execute(?array $params = null): bool {
                $this->idx = 0;
                return true;
            }
            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
                return $this->data[$this->idx++] ?? false;
            }
        };

        $mockPdo = new class($mockStmt) extends PDO {
            public array $executedSql = [];
            public function __construct(private PDOStatement $statement) {}
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
                $this->executedSql[] = $query;
                $this->statement->data = [
                    [
                        'id' => 1,
                        'ci_type' => 'server',
                        'schema_definition' => '[{"key":"os","label":"OS","type":"text","required":true}]',
                        'created_at' => '2026-10-25 00:00:00',
                        'updated_at' => '2026-10-25 00:00:00',
                    ]
                ];
                return $this->statement;
            }
            public function prepare(string $query, array $options = []): PDOStatement|false {
                $this->executedSql[] = $query;
                $this->statement->data = [
                    [
                        'id' => 1,
                        'ci_type' => 'server',
                        'schema_definition' => '[{"key":"os","label":"OS","type":"text","required":true}]',
                        'created_at' => '2026-10-25 00:00:00',
                        'updated_at' => '2026-10-25 00:00:00',
                    ]
                ];
                return $this->statement;
            }
        };

        $repo = new CmdbTypeTemplateRepository($mockPdo);
        $all = $repo->findAll();
        $this->assertSame(1, count($all), 'FindAll liefert 1 Template');
        $this->assertSame(CiType::SERVER, $all['server']->ciType, 'CI Typ ist Server');

        $byType = $repo->findByType(CiType::SERVER);
        $this->assertNotNull($byType, 'FindByType liefert Template');
        $this->assertSame('os', $byType->fields[0]->key, 'Feld Key os gefunden');
    }

    public function testCmdbServiceSaveTypeTemplate(): void
    {
        $mockAuditRepo = new class extends AuditLogRepository {
            public ?RecordAuditLogDto $lastRecorded = null;
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int {
                $this->lastRecorded = $dto;
                return 1;
            }
        };

        $inMemoryTplRepo = new class extends CmdbTypeTemplateRepository {
            public array $templates = [];
            public function __construct() {}
            public function findAll(): array { return $this->templates; }
            public function findByType(CiType|CustomCiType|string $type): ?CmdbTypeTemplate {
                $key = is_string($type) ? strtolower(trim($type)) : $type->value;
                return $this->templates[$key] ?? null;
            }
            public function upsert(CiType|CustomCiType $type, array $fields): CmdbTypeTemplate {
                $normalizedFields = [];
                foreach ($fields as $f) {
                    $normalizedFields[] = $f instanceof CustomFieldDefinitionDto ? $f : CustomFieldDefinitionDto::fromArray((array)$f);
                }
                $tpl = new CmdbTypeTemplate(
                    id: 42,
                    ciType: $type,
                    fields: $normalizedFields,
                );
                $this->templates[$type->value] = $tpl;
                return $tpl;
            }
        };

        $mockPdo = new class extends PDO {
            private bool $tx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->tx = true; return true; }
            public function commit(): bool { $this->tx = false; return true; }
            public function rollBack(): bool { $this->tx = false; return true; }
            public function inTransaction(): bool { return $this->tx; }
        };

        $mockCmdbRepo = new class($mockPdo) extends CmdbRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
        };

        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable(); }
        };

        $auditLogger = new AuditLoggerService($mockAuditRepo, $clock);
        $service = new CmdbService($mockPdo, $mockCmdbRepo, $auditLogger, $clock, $inMemoryTplRepo);

        $saved = $service->saveTypeTemplate(CiType::DATABASE, [
            ['key' => 'engine', 'label' => 'DB-Engine', 'type' => 'select', 'options' => ['MySQL', 'PostgreSQL'], 'required' => true],
            ['key' => 'port', 'label' => 'Port', 'type' => 'number', 'required' => false],
            ['key' => 'invalid key with spaces', 'label' => 'Bereinigt', 'type' => 'text'],
        ], userId: 42);

        $this->assertSame(CiType::DATABASE, $saved->ciType, 'CI Typ Database');
        $this->assertSame(3, count($saved->fields), '3 Felder gespeichert');
        $this->assertSame('invalid_key_with_spaces', $saved->fields[2]->key, 'Key wurde bereinigt');
        $this->assertNotNull($mockAuditRepo->lastRecorded, 'Audit Log wurde geschrieben');
        $this->assertSame('cmdb_template_updated', $mockAuditRepo->lastRecorded->action, 'Audit Action');
    }

    public function testCmdbServicePrepareAttributesStructured(): void
    {
        $inMemoryTplRepo = new class extends CmdbTypeTemplateRepository {
            public function __construct() {}
            public function findByType(CiType|CustomCiType|string $type): ?CmdbTypeTemplate {
                $key = is_string($type) ? strtolower(trim($type)) : $type->value;
                if ($key === CiType::SERVER->value) {
                    return new CmdbTypeTemplate(
                        id: 1,
                        ciType: CiType::SERVER,
                        fields: [
                            new CustomFieldDefinitionDto('os', 'Betriebssystem', CustomFieldType::TEXT, true),
                            new CustomFieldDefinitionDto('cpu_cores', 'CPU-Kerne', CustomFieldType::NUMBER, false),
                            new CustomFieldDefinitionDto('ram_gb', 'RAM (GB)', CustomFieldType::NUMBER, false),
                            new CustomFieldDefinitionDto('is_virtual', 'Virtuell', CustomFieldType::CHECKBOX, false),
                        ]
                    );
                }
                return null;
            }
        };

        $mockPdo = new class extends PDO { public function __construct() {} };
        $mockCmdbRepo = new class($mockPdo) extends CmdbRepository { public function __construct(PDO $p) { parent::__construct($p); } };
        $mockAuditRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int { return 1; }
        };
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable(); }
        };
        $auditLogger = new AuditLoggerService($mockAuditRepo, $clock);
        $service = new CmdbService($mockPdo, $mockCmdbRepo, $auditLogger, $clock, $inMemoryTplRepo);

        $structured = [
            'os'         => 'Ubuntu 24.04',
            'cpu_cores'  => '16',
            'ram_gb'     => '64.5',
            'is_virtual' => '1',
        ];

        $result = $service->prepareAttributesForCi(CiType::SERVER, $structured, null);

        $this->assertNotNull($result, 'Ergebnis nicht null');
        $this->assertSame('Ubuntu 24.04', $result['os'], 'OS geparst');
        $this->assertSame(16, $result['cpu_cores'], 'CPU int geparst');
        $this->assertSame(64.5, $result['ram_gb'], 'RAM float geparst');
        $this->assertSame(true, $result['is_virtual'], 'Checkbox bool geparst');
    }

    public function testCmdbServicePrepareAttributesRequiredFailure(): void
    {
        $inMemoryTplRepo = new class extends CmdbTypeTemplateRepository {
            public function __construct() {}
            public function findByType(CiType|CustomCiType|string $type): ?CmdbTypeTemplate {
                $key = is_string($type) ? strtolower(trim($type)) : $type->value;
                if ($key === CiType::SERVER->value) {
                    return new CmdbTypeTemplate(
                        id: 1,
                        ciType: CiType::SERVER,
                        fields: [
                            new CustomFieldDefinitionDto('os', 'Betriebssystem', CustomFieldType::TEXT, true),
                        ]
                    );
                }
                return null;
            }
        };

        $mockPdo = new class extends PDO { public function __construct() {} };
        $mockCmdbRepo = new class($mockPdo) extends CmdbRepository { public function __construct(PDO $p) { parent::__construct($p); } };
        $mockAuditRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int { return 1; }
        };
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable(); }
        };
        $auditLogger = new AuditLoggerService($mockAuditRepo, $clock);
        $service = new CmdbService($mockPdo, $mockCmdbRepo, $auditLogger, $clock, $inMemoryTplRepo);

        $caught = false;
        try {
            $service->prepareAttributesForCi(CiType::SERVER, ['os' => ''], null);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertStringContains("Das Zusatzfeld 'Betriebssystem' ist ein Pflichtfeld", $e->getMessage(), 'Fehlermeldung Pflichtfeld');
        }

        $this->assertTrue($caught, 'Pflichtfeld-Validierung ausgelöst');
    }

    public function testCmdbServicePrepareAttributesMergedWithExtraJson(): void
    {
        $inMemoryTplRepo = new class extends CmdbTypeTemplateRepository {
            public function __construct() {}
            public function findByType(CiType|CustomCiType|string $type): ?CmdbTypeTemplate {
                $key = is_string($type) ? strtolower(trim($type)) : $type->value;
                if ($key === CiType::WORKSTATION->value) {
                    return new CmdbTypeTemplate(
                        id: 1,
                        ciType: CiType::WORKSTATION,
                        fields: [
                            new CustomFieldDefinitionDto('os', 'Betriebssystem', CustomFieldType::TEXT, true),
                            new CustomFieldDefinitionDto('primary_user', 'Hauptnutzer', CustomFieldType::TEXT, false),
                        ]
                    );
                }
                return null;
            }
        };

        $mockPdo = new class extends PDO { public function __construct() {} };
        $mockCmdbRepo = new class($mockPdo) extends CmdbRepository { public function __construct(PDO $p) { parent::__construct($p); } };
        $mockAuditRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int { return 1; }
        };
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable(); }
        };
        $auditLogger = new AuditLoggerService($mockAuditRepo, $clock);
        $service = new CmdbService($mockPdo, $mockCmdbRepo, $auditLogger, $clock, $inMemoryTplRepo);

        $structured = [
            'os'           => 'macOS Sequoia',
            'primary_user' => 'Erika Musterfrau',
        ];

        // Freitext JSON mit zusätzlichen Feldern (z.B. aus automatischer Discovery oder Sonderdaten)
        $extraJson = json_encode([
            'discovery_mac' => '00:1B:44:11:3A:B7',
            'monitors'      => 2,
        ]);

        $merged = $service->prepareAttributesForCi(CiType::WORKSTATION, $structured, $extraJson);

        $this->assertNotNull($merged, 'Gemergtes Resultat nicht null');
        $this->assertSame('macOS Sequoia', $merged['os'], 'Vorlage-Feld os vorhanden');
        $this->assertSame('Erika Musterfrau', $merged['primary_user'], 'Vorlage-Feld primary_user vorhanden');
        $this->assertSame('00:1B:44:11:3A:B7', $merged['discovery_mac'], 'Extra-Feld discovery_mac erhalten');
        $this->assertSame(2, $merged['monitors'], 'Extra-Feld monitors erhalten');
    }

    public function testViewRenderTemplateVariableDoesNotGetOverwritten(): void
    {
        $ciType = CiType::SERVER;
        $template = new CmdbTypeTemplate(
            id: 1,
            ciType: $ciType,
            fields: [
                new CustomFieldDefinitionDto('os', 'Betriebssystem', CustomFieldType::TEXT, true),
            ],
        );

        $renderedHtml = null;
        \App\Core\Response::$htmlHandler = function (string $content, int $status) use (&$renderedHtml): never {
            $renderedHtml = $content;
            throw new \RuntimeException('EXIT_HTML');
        };

        try {
            \App\Core\View::render('admin/cmdb_templates/form', [
                'pageTitle'        => 'CMDB-Vorlage',
                'isCreate'         => false,
                'ciType'           => $ciType,
                'template'         => $template,
                'customFieldTypes' => [CustomFieldType::TEXT],
            ], null);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_HTML') {
                throw $e;
            }
        } finally {
            \App\Core\Response::$htmlHandler = null;
        }

        $this->assertNotNull($renderedHtml, 'View erfolgreich gerendert');
        $this->assertStringContains('Zusatzfelder konfigurieren', $renderedHtml, 'Formular-Abschnitt im HTML');
        $this->assertStringContains('Betriebssystem', $renderedHtml, 'Feldname im initialen JSON');
    }

    public function testCmdbTemplateControllerCreateAndStore(): void
    {
        $mockAuditRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int { return 1; }
        };
        $inMemoryTplRepo = new class extends CmdbTypeTemplateRepository {
            public array $templates = [];
            public function __construct() {}
            public function findAll(): array { return $this->templates; }
            public function findByType(CiType|CustomCiType|string $type): ?CmdbTypeTemplate {
                $key = is_string($type) ? strtolower(trim($type)) : $type->value;
                return $this->templates[$key] ?? null;
            }
            public function upsert(CiType|CustomCiType $type, array $fields): CmdbTypeTemplate {
                $normalizedFields = [];
                foreach ($fields as $f) {
                    $normalizedFields[] = $f instanceof CustomFieldDefinitionDto ? $f : CustomFieldDefinitionDto::fromArray((array)$f);
                }
                $tpl = new CmdbTypeTemplate(id: 10, ciType: $type, fields: $normalizedFields);
                $this->templates[$type->value] = $tpl;
                return $tpl;
            }
            public function upsertWithNumbering(
                CiType|CustomCiType $type,
                array $fields,
                ?\App\DTOs\CmdbNumberingRuleDto $ciNumberRule = null,
                ?\App\DTOs\CmdbNumberingRuleDto $assetTagRule = null,
                ?string $label = null,
                ?string $icon = null,
                ?bool $isSystem = null,
                ?bool $supportsPersonalAssignment = null,
            ): CmdbTypeTemplate {
                $normalizedFields = [];
                foreach ($fields as $f) {
                    $normalizedFields[] = $f instanceof CustomFieldDefinitionDto ? $f : CustomFieldDefinitionDto::fromArray((array)$f);
                }
                $resolvedType = CustomCiType::resolve($type->value, $label, $icon);
                $tpl = new CmdbTypeTemplate(
                    id:                   10,
                    ciType:               $resolvedType,
                    fields:               $normalizedFields,
                    ciNumberPattern:      $ciNumberRule?->pattern,
                    assetTagPattern:      $assetTagRule?->pattern,
                    label:                $label,
                    icon:                 $icon,
                    isSystem:             $isSystem ?? ($resolvedType instanceof CiType),
                );
                $this->templates[$type->value] = $tpl;
                return $tpl;
            }
        };
        $mockPdo = new class extends PDO { public function __construct() {} };
        $mockCmdbRepo = new class($mockPdo) extends CmdbRepository { public function __construct(PDO $p) { parent::__construct($p); } };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($mockAuditRepo, $clock);
        $service = new CmdbService($mockPdo, $mockCmdbRepo, $auditLogger, $clock, $inMemoryTplRepo);

        $controller = new CmdbTemplateController($service);

        // 1. Create action (ohne ?type -> echtes Erstellungsformular für neuen Gerätetyp, F-109)
        $renderedHtml = null;
        \App\Core\Response::$htmlHandler = function (string $content, int $status) use (&$renderedHtml): never {
            $renderedHtml = $content;
            throw new \RuntimeException('EXIT_HTML');
        };

        try {
            $req = new Request();
            $controller->create($req);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_HTML') {
                throw $e;
            }
        } finally {
            \App\Core\Response::$htmlHandler = null;
        }

        $this->assertNotNull($renderedHtml, 'Create-Formular gerendert');
        $this->assertStringContains('Neuen Gerätetyp &amp; Vorlage erstellen', $renderedHtml, 'Titel Create-Modus');
        $this->assertStringContains('id="ci_type_label"', $renderedHtml, 'Eingabefeld für neuen Gerätetyp-Namen vorhanden');
        $this->assertStringContains('id="ci_type_key"', $renderedHtml, 'Eingabefeld für neuen technischen Schlüssel vorhanden');

        // 2. Store action: neuen benutzerdefinierten Gerätetyp „Drucker“ (printer) anlegen
        $redirectUrl = null;
        \App\Core\Response::$redirectHandler = function (string $url, int $statusCode = 302) use (&$redirectUrl): never {
            $redirectUrl = $url;
            throw new \RuntimeException('EXIT_REDIRECT');
        };

        try {
            $_POST = [
                'label'            => 'Drucker',
                'ci_type'          => 'printer',
                'icon'             => 'printer',
                'form_schema_json' => json_encode([
                    ['key' => 'toner_model', 'label' => 'Toner-Modell', 'type' => 'text', 'required' => true],
                ]),
            ];
            $storeReq = new Request();
            $controller->store($storeReq);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_REDIRECT') {
                throw $e;
            }
        } finally {
            \App\Core\Response::$redirectHandler = null;
            $_POST = [];
        }

        $this->assertSame('/admin/cmdb/templates', $redirectUrl, 'Redirect nach erfolgreichem Anlegen');
        $saved = $service->getTypeTemplate('printer');
        $this->assertNotNull($saved, 'Benutzerdefinierter Gerätetyp Drucker wurde gespeichert');
        $this->assertSame('Drucker', $saved->displayLabel(), 'Anzeigename Drucker gespeichert');
        $this->assertSame('printer', $saved->iconKey(), 'Symbol printer gespeichert');
        $this->assertSame(1, count($saved->fields), '1 Feld gespeichert');
        $this->assertSame('toner_model', $saved->fields[0]->key, 'Feld Key toner_model');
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
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Suche '{$needle}' in '{$haystack}')");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new CmdbTypeTemplatesTest())->runAll();
}
