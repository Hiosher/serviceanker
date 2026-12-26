<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\CmdbController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\Core\Request;
use App\DTOs\CreateServiceRequestDto;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\DecideApprovalDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\WorkflowStepDefinitionDto;
use App\Enums\ApprovalStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CustomFieldType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowConditionOperator;
use App\Events\ApprovalRequestedEvent;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\ConfigurationItem;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AssetLabelService;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\CmdbService;
use App\Services\PriorityMatrixService;
use App\Services\ServiceCatalogValidator;
use App\Services\SlaCalculatorService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockDynamicWorkflowPdo')) {
    final class MockDynamicWorkflowPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;
        public int $nextInsertId = 1;
        public array $workflowSteps = [];

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string { return (string) $this->nextInsertId; }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new class($this, $query) extends PDOStatement {
                private array $rows = [];
                private int $cursor = 0;

                public function __construct(private MockDynamicWorkflowPdo $pdo, private string $query) {}

                public function execute(?array $params = null): bool
                {
                    $params = $params ?? [];
                    if (str_contains($this->query, 'INSERT INTO `ticket_workflow_steps`')) {
                        $id = $this->pdo->nextInsertId++;
                        $this->pdo->workflowSteps[$id] = [
                            'id'                      => $id,
                            'ticket_id'               => (int) ($params[':ticket_id'] ?? 0),
                            'step_key'                => (string) ($params[':step_key'] ?? ''),
                            'name'                    => (string) ($params[':name'] ?? ''),
                            'step_type'               => (string) ($params[':step_type'] ?? 'approval'),
                            'status'                  => (string) ($params[':status'] ?? 'waiting'),
                            'depends_on'              => (string) ($params[':depends_on'] ?? '[]'),
                            'is_visible_to_requester' => (int) ($params[':is_visible_to_requester'] ?? 1),
                            'config'                  => (string) ($params[':config'] ?? '{}'),
                            'linked_entity_type'      => $params[':linked_entity_type'] ?? null,
                            'linked_entity_id'        => $params[':linked_entity_id'] ?? null,
                            'created_at'              => '2026-10-19 10:00:00',
                            'updated_at'              => '2026-10-19 10:00:00',
                            'completed_at'            => null,
                            'error_message'           => null,
                        ];
                    } elseif (str_contains($this->query, 'UPDATE `ticket_workflow_steps`') && str_contains($this->query, 'SET `status` = :status')) {
                        $id = (int) ($params[':id'] ?? 0);
                        if (isset($this->pdo->workflowSteps[$id])) {
                            $this->pdo->workflowSteps[$id]['status'] = $params[':status'] ?? $this->pdo->workflowSteps[$id]['status'];
                            if (isset($params[':completed_at'])) {
                                $this->pdo->workflowSteps[$id]['completed_at'] = $params[':completed_at'];
                            }
                            if (isset($params[':linked_entity_id'])) {
                                $this->pdo->workflowSteps[$id]['linked_entity_id'] = $params[':linked_entity_id'];
                            }
                            if (isset($params[':linked_entity_type'])) {
                                $this->pdo->workflowSteps[$id]['linked_entity_type'] = $params[':linked_entity_type'];
                            }
                        }
                    } elseif (str_contains($this->query, 'SELECT') && str_contains($this->query, 'ticket_workflow_steps')) {
                        $ticketId = (int) ($params[':ticket_id'] ?? 0);
                        $id = (int) ($params[':id'] ?? 0);
                        $this->rows = [];
                        foreach ($this->pdo->workflowSteps as $step) {
                            if ($ticketId > 0 && $step['ticket_id'] === $ticketId) {
                                $this->rows[] = $step;
                            } elseif ($id > 0 && $step['id'] === $id) {
                                $this->rows[] = $step;
                            }
                        }
                        $this->cursor = 0;
                    }
                    return true;
                }

                public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                {
                    if ($this->cursor < count($this->rows)) {
                        return $this->rows[$this->cursor++];
                    }
                    return false;
                }
            };
        }
    }
}

/**
 * Unit-Test-Suite für Feature 015:
 * Dynamische Vorlagen & CMDB-Workflows (Conditional Logic, CMDB-Integration & Auto-Fill, Dataowner-Approval)
 */
final class DynamicTemplatesCmdbWorkflowsTest
{
    private int $assertions = 0;
    private MockDynamicWorkflowPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-19 10:00:00');
            }
        };
        $this->pdo = new MockDynamicWorkflowPdo();
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für Feature 015: Dynamic Templates, CMDB & Workflows..." . PHP_EOL;

        $this->testEnumsAndDtoStructures();
        $this->testWorkflowConditionOperatorEvaluation();
        $this->testServiceCatalogValidatorConditionalLogicAndOmission();
        $this->testCmdbControllerOptionsAndAttributesEndpoints();
        $this->testTicketServiceCreateServiceRequestWithCmdbCiLinksAssetAtomically();
        $this->testApprovalWorkflowServiceConditionalStepsAndAutoApprovalByDataowner();
        $this->testDataownerCanDecideAssignedApproval();
        $this->testMigrationFileSyntaxAndIntegrity();

        echo "✅ [OK] DynamicTemplatesCmdbWorkflowsTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testEnumsAndDtoStructures(): void
    {
        // 1. CustomFieldType
        $this->assertSame('cmdb_ci', CustomFieldType::CMDB_CI->value, 'CustomFieldType CMDB_CI value');
        $this->assertSame('cmdb_attribute', CustomFieldType::CMDB_ATTRIBUTE->value, 'CustomFieldType CMDB_ATTRIBUTE value');
        $this->assertSame('CMDB-Element (Auswahl)', CustomFieldType::CMDB_CI->label(), 'CustomFieldType CMDB_CI label');
        $this->assertSame('CMDB-Attribut', CustomFieldType::CMDB_ATTRIBUTE->label(), 'CustomFieldType CMDB_ATTRIBUTE label');
        $this->assertSame('select', CustomFieldType::CMDB_CI->inputType(), 'CustomFieldType CMDB_CI inputType');
        $this->assertSame('text', CustomFieldType::CMDB_ATTRIBUTE->inputType(), 'CustomFieldType CMDB_ATTRIBUTE inputType');

        // 2. WorkflowApproverSource
        $this->assertSame('role', WorkflowApproverSource::ROLE->value, 'WorkflowApproverSource ROLE value');
        $this->assertSame('ci_owner', WorkflowApproverSource::CI_OWNER->value, 'WorkflowApproverSource CI_OWNER value');
        $this->assertSame('user', WorkflowApproverSource::USER->value, 'WorkflowApproverSource USER value');

        // 3. CustomFieldDefinitionDto
        $fieldDto = new CustomFieldDefinitionDto(
            key: 'selected_app',
            label: 'Betroffenes Software-System',
            type: CustomFieldType::CMDB_CI,
            required: true,
            dependsOn: [
                'field' => 'request_type',
                'operator' => 'equals',
                'value' => 'software_access',
            ],
            ciType: 'software',
            sourceField: null,
            ciAttribute: null,
            readOnly: false,
        );

        $arrayData = $fieldDto->toArray();
        $this->assertSame('selected_app', $arrayData['name'], 'CustomFieldDefinitionDto toArray name');
        $this->assertSame('cmdb_ci', $arrayData['type'], 'CustomFieldDefinitionDto toArray type');
        $this->assertSame('software_access', $arrayData['depends_on']['value'], 'CustomFieldDefinitionDto depends_on value');
        $this->assertSame('software', $arrayData['ci_type'], 'CustomFieldDefinitionDto ci_type');

        $restored = CustomFieldDefinitionDto::fromArray($arrayData);
        $this->assertSame(CustomFieldType::CMDB_CI, $restored->type, 'CustomFieldDefinitionDto fromArray type');
        $this->assertSame('software', $restored->ciType, 'CustomFieldDefinitionDto fromArray ciType');
        $this->assertSame('software_access', $restored->dependsOn['value'] ?? null, 'CustomFieldDefinitionDto fromArray dependsOn');

        // 4. WorkflowStepDefinitionDto
        $stepDto = new WorkflowStepDefinitionDto(
            stepNumber: 1,
            name: 'Dataowner-Freigabe',
            approverSource: WorkflowApproverSource::CI_OWNER,
            sourceCiField: 'selected_app',
            roleSlug: 'dataowner',
            userId: null,
            autoApproveIfRequester: true,
            condition: [
                'field' => 'env',
                'operator' => 'equals',
                'value' => 'production',
            ],
        );

        $stepArray = $stepDto->toArray();
        $this->assertSame(1, $stepArray['step_number'], 'WorkflowStepDefinitionDto toArray step_number');
        $this->assertSame('ci_owner', $stepArray['approver_source'], 'WorkflowStepDefinitionDto toArray approver_source');
        $this->assertTrue($stepArray['auto_approve_if_requester'], 'WorkflowStepDefinitionDto toArray auto_approve_if_requester');

        $restoredStep = WorkflowStepDefinitionDto::fromArray($stepArray);
        $this->assertSame(WorkflowApproverSource::CI_OWNER, $restoredStep->approverSource, 'WorkflowStepDefinitionDto fromArray source');
        $this->assertTrue($restoredStep->autoApproveIfRequester, 'WorkflowStepDefinitionDto fromArray autoApprove');
        $this->assertSame('production', $restoredStep->condition['value'] ?? null, 'WorkflowStepDefinitionDto condition value');
    }

    private function testWorkflowConditionOperatorEvaluation(): void
    {
        // EQUALS
        $eq = WorkflowConditionOperator::EQUALS;
        $this->assertTrue($eq->evaluate('yes', 'yes'), 'EQUALS exact match');
        $this->assertTrue($eq->evaluate('1', true), 'EQUALS string 1 vs boolean true');
        $this->assertTrue($eq->evaluate(true, '1'), 'EQUALS boolean true vs string 1');
        $this->assertTrue($eq->evaluate(true, 'true'), 'EQUALS boolean true vs string true');
        $this->assertTrue($eq->evaluate(false, 'false'), 'EQUALS boolean false vs string false');
        $this->assertTrue($eq->evaluate('production', 'production'), 'EQUALS exact match');
        $this->assertFalse($eq->evaluate('dev', 'production'), 'EQUALS mismatch');

        // NOT_EQUALS
        $neq = WorkflowConditionOperator::NOT_EQUALS;
        $this->assertTrue($neq->evaluate('dev', 'production'), 'NOT_EQUALS match');
        $this->assertFalse($neq->evaluate('production', 'production'), 'NOT_EQUALS mismatch');

        // IN
        $in = WorkflowConditionOperator::IN;
        $this->assertTrue($in->evaluate('software', 'server,software,storage'), 'IN string comma-separated list');
        $this->assertTrue($in->evaluate('storage', ['server', 'software', 'storage']), 'IN array list');
        $this->assertFalse($in->evaluate('network', 'server,software,storage'), 'IN not found in list');

        // IS_NOT_EMPTY
        $notEmpty = WorkflowConditionOperator::IS_NOT_EMPTY;
        $this->assertTrue($notEmpty->evaluate('hello', null), 'IS_NOT_EMPTY non-empty string');
        $this->assertTrue($notEmpty->evaluate(123, null), 'IS_NOT_EMPTY non-empty integer');
        $this->assertTrue($notEmpty->evaluate(['item'], null), 'IS_NOT_EMPTY non-empty array');
        $this->assertFalse($notEmpty->evaluate('', null), 'IS_NOT_EMPTY empty string');
        $this->assertFalse($notEmpty->evaluate(null, null), 'IS_NOT_EMPTY null');
        $this->assertFalse($notEmpty->evaluate([], null), 'IS_NOT_EMPTY empty array');
        $this->assertFalse($notEmpty->evaluate(false, null), 'IS_NOT_EMPTY false');
    }

    private function testServiceCatalogValidatorConditionalLogicAndOmission(): void
    {
        $validator = new ServiceCatalogValidator();

        $formSchema = [
            [
                'name'     => 'needs_hardware',
                'label'    => 'Hardware erforderlich?',
                'type'     => 'checkbox',
                'required' => false,
            ],
            [
                'name'       => 'hardware_type',
                'label'      => 'Hardware-Typ',
                'type'       => 'select',
                'required'   => true, // Ist Pflichtfeld, aber nur wenn needs_hardware == '1' / true
                'options'    => ['laptop', 'monitor'],
                'depends_on' => [
                    'field'    => 'needs_hardware',
                    'operator' => 'equals',
                    'value'    => '1',
                ],
            ],
            [
                'name'       => 'ci_choice',
                'label'      => 'Betroffenes CI',
                'type'       => 'cmdb_ci',
                'required'   => true,
            ],
            [
                'name'       => 'ci_owner_display',
                'label'      => 'Dataowner',
                'type'       => 'cmdb_attribute',
                'required'   => false,
            ],
        ];

        $item = $this->createCatalogItem(
            id: 1,
            slug: 'test-hw',
            name: 'Test Hardware Service',
            category: 'hardware',
            description: 'Test Description',
            formSchema: $formSchema,
        );

        // Fall 1: needs_hardware ist NICHT aktiv (0 / leer).
        // Obwohl hardware_type required=true ist, darf kein Fehler auftreten!
        // Etwaige mitgeschickte Phantom-Daten für hardware_type müssen im Normalisierungs-Schritt entfernt werden.
        $submitted1 = [
            'needs_hardware'   => '0',
            'hardware_type'    => 'laptop', // Phantom-Wert
            'ci_choice'        => '42',
            'ci_owner_display' => 'Alice Admin',
        ];

        $normalized1 = $validator->validateAndNormalize($item, $submitted1);
        $this->assertSame(42, $normalized1['ci_choice'], 'cmdb_ci normalized to integer');
        $this->assertSame('Alice Admin', $normalized1['ci_owner_display'], 'cmdb_attribute string preserved');
        $this->assertFalse(isset($normalized1['hardware_type']), 'Inactive dependent field phantom data stripped from normalized array');

        // Fall 2: needs_hardware ist aktiv (1). hardware_type ist leer -> ValidationException!
        $submitted2 = [
            'needs_hardware' => '1',
            'hardware_type'  => '',
            'ci_choice'      => '42',
        ];

        $exceptionThrown = false;
        try {
            $validator->validateAndNormalize($item, $submitted2);
        } catch (ValidationException $e) {
            $exceptionThrown = true;
            $this->assertStringContains('Hardware-Typ', $e->getMessage(), 'Validation error mentions active required field');
        }
        $this->assertTrue($exceptionThrown, 'ValidationException thrown when active dependent field is missing');

        // Fall 3: needs_hardware ist aktiv (1). hardware_type ist gültig ausgefüllt -> Erfolg.
        $submitted3 = [
            'needs_hardware' => '1',
            'hardware_type'  => 'laptop',
            'ci_choice'      => '105',
        ];

        $normalized3 = $validator->validateAndNormalize($item, $submitted3);
        $this->assertSame('laptop', $normalized3['hardware_type'], 'Active dependent field preserved');
        $this->assertSame(105, $normalized3['ci_choice'], 'cmdb_ci normalized to integer');
    }

    private function testCmdbControllerOptionsAndAttributesEndpoints(): void
    {
        // 1. Signature & Method checks via Reflection
        $cmdbRef = new ReflectionClass(CmdbController::class);
        $this->assertTrue($cmdbRef->hasMethod('options'), 'CmdbController::options exists');
        $this->assertTrue($cmdbRef->hasMethod('attributes'), 'CmdbController::attributes exists');

        $optionsParams = $cmdbRef->getMethod('options')->getParameters();
        $t1 = $optionsParams[0]->getType();
        $this->assertSame('App\Core\Request', $t1 instanceof ReflectionNamedType ? $t1->getName() : (string) $t1, 'CmdbController::options 1st param is Request');

        $attrParams = $cmdbRef->getMethod('attributes')->getParameters();
        $t2 = $attrParams[0]->getType();
        $this->assertSame('App\Core\Request', $t2 instanceof ReflectionNamedType ? $t2->getName() : (string) $t2, 'CmdbController::attributes 1st param is Request');

        $rootDir = dirname(__DIR__, 2);
        // 2. Subprocess execution to verify exact JSON Envelope responses
        $script = "require_once '" . addslashes($rootDir) . "/app/Core/Autoloader.php';\n"
            . "\\App\\Core\\Autoloader::register('" . addslashes($rootDir) . "');\n"
            . <<<'PHP'
class SubTestPdo extends PDO {
    public function __construct() {}
}
$pdo = new SubTestPdo();
$clock = new class implements App\Core\ClockInterface {
    public function now(): DateTimeImmutable { return new DateTimeImmutable('2026-10-19 10:00:00'); }
};
$auditRepo = new App\Repositories\AuditLogRepository($pdo);
$auditService = new App\Services\AuditLoggerService($auditRepo, $clock);

$ciSoftware = new App\Models\ConfigurationItem(
    id: 10,
    ciNumber: 'CI-SW-010',
    name: 'GitLab Enterprise',
    type: App\Enums\CiType::SOFTWARE,
    status: App\Enums\CiStatus::OPERATIONAL,
    ownerId: 5,
    ownerName: 'DevOps Lead',
    location: 'Cloud',
    ipAddress: '10.0.0.10',
    attributes: ['version' => '17.2'],
    createdAt: new DateTimeImmutable('2026-10-19 10:00:00'),
    updatedAt: new DateTimeImmutable('2026-10-19 10:00:00'),
    assetTag: 'AST-SW-010'
);

$ciServer = new App\Models\ConfigurationItem(
    id: 20,
    ciNumber: 'CI-SRV-020',
    name: 'App Server 01',
    type: App\Enums\CiType::SERVER,
    status: App\Enums\CiStatus::OPERATIONAL,
    ownerId: 6,
    ownerName: 'Sysadmin',
    location: 'DC1',
    ipAddress: '10.0.0.20',
    attributes: null,
    createdAt: new DateTimeImmutable('2026-10-19 10:00:00'),
    updatedAt: new DateTimeImmutable('2026-10-19 10:00:00'),
    assetTag: 'AST-SRV-020'
);

$cmdbRepo = new class($pdo, [$ciSoftware, $ciServer]) extends App\Repositories\CmdbRepository {
    private array $items;
    public function __construct(PDO $pdo, array $items) {
        $this->items = $items;
    }
    public function findAll(App\Enums\CiType|App\Models\CustomCiType|null $type = null, ?App\Enums\CiStatus $status = null, ?string $search = null): array {
        $res = [];
        foreach ($this->items as $item) {
            if ($type !== null && $item->type !== $type) continue;
            $res[] = $item;
        }
        return $res;
    }
    public function findById(int $id): ?App\Models\ConfigurationItem {
        foreach ($this->items as $item) {
            if ($item->id === $id) return $item;
        }
        return null;
    }
};

$_SESSION = [
    'user_id'     => 1,
    'role_slug'   => 'agent',
    'base_role'   => 'agent',
    'permissions' => ['cmdb.view', 'ticket.work'],
];
$cmdbService = new App\Services\CmdbService($pdo, $cmdbRepo, $auditService, $clock);
$controller = new App\Controllers\CmdbController($cmdbService);

$mode = $argv[1] ?? 'options';
if ($mode === 'options') {
    $_GET['type'] = 'software';
    $req = new App\Core\Request('GET', '/api/cmdb/options', $_GET, []);
    $controller->options($req);
} elseif ($mode === 'attributes_found') {
    $req = new App\Core\Request('GET', '/api/cmdb/10/attributes', [], []);
    $controller->attributes($req, 10);
} elseif ($mode === 'attributes_404') {
    $req = new App\Core\Request('GET', '/api/cmdb/999/attributes', [], []);
    $controller->attributes($req, 999);
}
PHP;

        $tmpFile = sys_get_temp_dir() . '/cmdb_test_' . uniqid() . '.php';
        file_put_contents($tmpFile, "<?php\n" . $script);

        try {
            // Test 1: GET /api/cmdb/options?type=software
            $output1 = shell_exec(sprintf('php %s options 2>&1', escapeshellarg($tmpFile)));
            $json1 = json_decode((string) $output1, true);
            $this->assertTrue(is_array($json1) && ($json1['success'] ?? false) === true, 'GET /api/cmdb/options returns success. Output was: ' . $output1);
            $this->assertCount(1, $json1['data'], 'Only software CIs returned');
            $this->assertSame('GitLab Enterprise', $json1['data'][0]['name'], 'Returned software CI name');
            $this->assertSame('software', $json1['data'][0]['type'], 'Returned CI type');

            // Test 2: GET /api/cmdb/10/attributes
            $output2 = shell_exec(sprintf('php %s attributes_found 2>/dev/null', escapeshellarg($tmpFile)));
            $json2 = json_decode((string) $output2, true);
            $this->assertTrue(is_array($json2) && ($json2['success'] ?? false) === true, 'GET /api/cmdb/10/attributes returns success');
            $this->assertSame(10, $json2['data']['id'], 'Attribute ID');
            $this->assertSame(5, $json2['data']['owner_id'], 'Attribute owner_id');
            $this->assertSame('DevOps Lead', $json2['data']['owner_name'], 'Attribute owner_name');
            $this->assertSame('10.0.0.10', $json2['data']['ip_address'], 'Attribute ip_address');

            // Test 3: GET /api/cmdb/999/attributes -> 404
            $output3 = shell_exec(sprintf('php %s attributes_404 2>/dev/null', escapeshellarg($tmpFile)));
            $json3 = json_decode((string) $output3, true);
            $this->assertTrue(is_array($json3) && ($json3['success'] ?? false) === false, 'Non-existent CI returns failure');
            $this->assertSame(404, $json3['error']['code'] ?? null, '404 error code returned');
        } finally {
            if (file_exists($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }

    private function testTicketServiceCreateServiceRequestWithCmdbCiLinksAssetAtomically(): void
    {
        $mockPdo = new MockDynamicWorkflowPdo();

        $catalogItem = $this->createCatalogItem(
            id: 1,
            slug: 'gitlab-projekt',
            name: 'GitLab Projekt anfordern',
            category: 'software',
            description: 'Projekt im zentralen GitLab',
            formSchema: [
                [
                    'name'     => 'project_name',
                    'label'    => 'Projektname',
                    'type'     => 'text',
                    'required' => true,
                ],
                [
                    'name'     => 'target_ci',
                    'label'    => 'GitLab Instanz',
                    'type'     => 'cmdb_ci',
                    'ci_type'  => 'software',
                    'required' => true,
                ],
            ],
        );

        $ticket = $this->createTicket(
            id:            555,
            requesterId:   12,
            catalogItemId: 1,
            customFields:  ['project_name' => 'Neuentwicklung', 'target_ci' => 101],
        );

        $ticketRepo = new class($mockPdo, $ticket, $catalogItem) extends TicketRepository {
            public bool $created = false;
            public function __construct(PDO $pdo, private Ticket $ticket, private ServiceCatalogItem $catalogItem) {
                parent::__construct($pdo);
            }
            public function insertTicket(
                string $ticketNumber,
                TicketType $type,
                ?int $catalogItemId,
                int $requesterId,
                ?int $assignedAgentId,
                string $title,
                string $description,
                string $category,
                TicketStatus $status,
                Impact $impact,
                Urgency $urgency,
                Priority $priority,
                ?array $customFields,
                DateTimeImmutable $nowUtc,
                int $serviceCenterId = 1,
            ): int {
                $this->created = true;
                return $this->ticket->id;
            }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
            public function findById(int $id): ?Ticket {
                return $this->ticket->id === $id ? $this->ticket : null;
            }
            public function findCatalogItemById(int $id): ?ServiceCatalogItem {
                return $this->catalogItem->id === $id ? $this->catalogItem : null;
            }
        };

        $linkedAssets = [];
        $cmdbRepo = new class($mockPdo, $linkedAssets) extends CmdbRepository {
            public function __construct(PDO $pdo, public array &$linkedAssetsRef) {}
            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int {
                $this->linkedAssetsRef[] = [
                    'ticket_id'    => $ticketId,
                    'ci_id'        => $ciId,
                    'relationship' => $impactType,
                ];
                return 1;
            }
        };

        $userRepo = new class($mockPdo) extends UserRepository {
            public function __construct(PDO $pdo) {}
            public function findById(int $id): ?User {
                return UserRepository::hydrateUser([
                    'id'            => $id,
                    'role_id'       => 1,
                    'role_name'     => 'requester',
                    'role_slug'     => 'requester',
                    'username'      => 'user' . $id,
                    'email'         => 'user@example.local',
                    'password_hash' => 'hash',
                    'first_name'    => 'Test',
                    'last_name'     => 'User',
                    'is_active'     => 1,
                    'created_at'    => '2026-10-19 10:00:00',
                    'updated_at'    => '2026-10-19 10:00:00',
                ]);
            }
        };

        $slaRepo = new class($mockPdo) extends SlaRepository {
            public function __construct(PDO $pdo) {
                parent::__construct($pdo);
            }
            public function findActiveRoutingRules(): array {
                return [];
            }
        };

        $auditRepo = new class($mockPdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                return 1;
            }
        };

        $stateMachine = new TicketStateMachine();
        $catalogValidator = new ServiceCatalogValidator();
        $slaCalculator = new SlaCalculatorService($this->clock, $slaRepo);
        $priorityMatrix = new PriorityMatrixService($slaCalculator, $this->clock);
        $attachmentService = (new ReflectionClass(AttachmentService::class))->newInstanceWithoutConstructor();
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);
        $dispatcher = new EventDispatcher();

        $ticketService = new TicketService(
            pdo:                     $mockPdo,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            slaRepository:           $slaRepo,
            stateMachine:            $stateMachine,
            catalogValidator:        $catalogValidator,
            priorityMatrix:          $priorityMatrix,
            slaCalculator:           $slaCalculator,
            attachmentService:       $attachmentService,
            auditLogger:             $auditLogger,
            eventDispatcher:         $dispatcher,
            clock:                   $this->clock,
            cmdbRepository:          $cmdbRepo,
            approvalWorkflowService: null,
        );

        $dto = new CreateServiceRequestDto(
            catalogItemId:   1,
            title:           'GitLab Projekt anfordern: Neuentwicklung',
            description:     'Neues Projekt',
            urgency:         Urgency::MEDIUM,
            customFields:    [
                'project_name' => 'Neuentwicklung',
                'target_ci'    => 101,
            ],
            requesterId:     12,
            attachment:      null,
            ipAddress:       '127.0.0.1',
            userAgent:       'PHPUnit',
            serviceCenterId: 1,
        );

        $createdTicket = $ticketService->createServiceRequest($dto);

        $this->assertSame(555, $createdTicket->id, 'Ticket created successfully');
        $this->assertSame(1, $mockPdo->beginTransactionCalls, 'DB transaction started');
        $this->assertSame(1, $mockPdo->commitCalls, 'DB transaction committed');
        $this->assertCount(1, $linkedAssets, 'Asset linked to ticket');
        $this->assertSame(555, $linkedAssets[0]['ticket_id'], 'Asset link ticket ID');
        $this->assertSame(101, $linkedAssets[0]['ci_id'], 'Asset link CI ID');
        $this->assertSame('affected', $linkedAssets[0]['relationship'], 'Asset link relationship');
    }

    private function testApprovalWorkflowServiceConditionalStepsAndAutoApprovalByDataowner(): void
    {
        $mockPdo = new MockDynamicWorkflowPdo();

        $ci = new ConfigurationItem(
            id: 200,
            ciNumber: 'CI-SW-200',
            name: 'SAP Accounting Modul',
            type: CiType::SOFTWARE,
            status: CiStatus::OPERATIONAL,
            ownerId: 44, // Dataowner ist User ID 44
            ownerName: 'Finance Dataowner',
            location: 'On-Prem',
            ipAddress: null,
            attributes: null,
            createdAt: new DateTimeImmutable('2026-10-19 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-10-19 10:00:00'),
        );

        $insertedApprovals = [];
        $approvalDecisions = [];

        $cmdbRepo = new class($mockPdo, $ci, $insertedApprovals, $approvalDecisions) extends CmdbRepository {
            private int $counter = 1;
            public function __construct(
                PDO $pdo,
                private ConfigurationItem $ci,
                public array &$insertedRef,
                public array &$decisionsRef
            ) {}

            public function findById(int $id): ?ConfigurationItem {
                return $this->ci->id === $id ? $this->ci : null;
            }

            public function insertApproval(
                int $ticketId,
                int $stepNumber,
                ?int $approverId,
                string $roleSlug,
                ApprovalStatus $status = ApprovalStatus::PENDING,
                string $approverSource = 'role',
                ?int $deputyUserId = null,
                ?int $positionId = null,
                ?int $customGroupId = null,
                ?string $ldapGroupName = null,
            ): int {
                $id = $this->counter++;
                $this->insertedRef[$id] = [
                    'id'              => $id,
                    'ticket_id'       => $ticketId,
                    'step_number'     => $stepNumber,
                    'approver_id'     => $approverId,
                    'role_slug'       => $roleSlug,
                    'status'          => $status,
                    'approver_source' => $approverSource,
                    'deputy_user_id'  => $deputyUserId,
                    'position_id'     => $positionId,
                    'custom_group_id' => $customGroupId,
                    'ldap_group_name' => $ldapGroupName,
                ];
                return $id;
            }

            public function updateApprovalDecision(
                int $approvalId,
                ApprovalStatus $status,
                ?string $comment,
                ?int $approverId,
                DateTimeImmutable $decidedAtUtc,
                ?int $decidedByUserId = null,
                bool $isOverride = false,
            ): void {
                $this->decisionsRef[$approvalId] = [
                    'status'             => $status,
                    'comment'            => $comment,
                    'approver_id'        => $approverId,
                    'decided_at_utc'     => $decidedAtUtc,
                    'decided_by_user_id' => $decidedByUserId,
                    'is_override'        => $isOverride,
                ];
                if (isset($this->insertedRef[$approvalId])) {
                    $this->insertedRef[$approvalId]['status'] = $status;
                }
            }

            public function findApprovalById(int $id): ?TicketApproval {
                $entry = $this->insertedRef[$id] ?? null;
                if ($entry === null) return null;
                return new TicketApproval(
                    id:           $id,
                    ticketId:     $entry['ticket_id'],
                    stepNumber:   $entry['step_number'],
                    approverId:   $entry['approver_id'],
                    approverName: null,
                    roleSlug:     $entry['role_slug'],
                    status:       $entry['status'],
                    comment:      null,
                    decidedAt:    null,
                    createdAt:    new DateTimeImmutable('2026-10-19 10:00:00'),
                );
            }
        };

        $recordedLogs = [];
        $auditRepo = new class($mockPdo, $recordedLogs) extends AuditLogRepository {
            public function __construct(PDO $pdo, public array &$recordedRef) {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->recordedRef[] = $dto;
                return 1;
            }
        };

        $dispatchedEvents = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->listen(ApprovalRequestedEvent::class, new class($dispatchedEvents) implements \App\Events\Contracts\EventListenerInterface {
            public function __construct(private array &$events) {}
            public function handle(object $event): void {
                $this->events[] = $event;
            }
        });

        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        // Catalog-Item mit 2 Workflow-Schritten:
        // Schritt 1: ci_owner (auto_approve_if_requester: true)
        // Schritt 2: role = 'management', Bedingung: classification == 'confidential'
        $workflowDefinition = [
            [
                'step_number'               => 1,
                'title'                     => 'Dataowner Freigabe',
                'approver_source'           => 'ci_owner',
                'source_ci_field'           => 'target_ci',
                'role_slug'                 => 'dataowner',
                'user_id'                   => null,
                'auto_approve_if_requester' => true,
                'condition'                 => null,
            ],
            [
                'step_number'               => 2,
                'title'                     => 'Management Freigabe',
                'approver_source'           => 'role',
                'source_ci_field'           => null,
                'role_slug'                 => 'management',
                'user_id'                   => null,
                'auto_approve_if_requester' => false,
                'condition'                 => [
                    'field'    => 'classification',
                    'operator' => 'equals',
                    'value'    => 'confidential',
                ],
            ],
        ];

        $catalogItem = $this->createCatalogItem(
            id: 1,
            slug: 'sap-auth',
            name: 'SAP Berechtigung',
            category: 'software',
            description: 'SAP Rolle buchen',
            formSchema: [],
            requiresApproval: true,
            workflowDefinition: $workflowDefinition,
        );

        // --- SUB-CASE A: Requester (User 44) IST der Dataowner von CI 200. ---
        // Classification ist 'internal' (Bedingung für Schritt 2 nicht erfüllt)
        $ticketA = $this->createTicket(
            id:            701,
            requesterId:   44,
            catalogItemId: 1,
            customFields:  ['target_ci' => 200, 'classification' => 'internal'],
            impact:        Impact::HIGH,
            urgency:       Urgency::MEDIUM,
            priority:      Priority::P2_HIGH,
        );

        $ticketRepoA = new class($mockPdo, $ticketA) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $ticket) {}
            public function findById(int $id): ?Ticket { return $this->ticket; }
        };

        $workflowServiceA = new ApprovalWorkflowService(
            pdo:             $mockPdo,
            cmdbRepository:  $cmdbRepo,
            ticketRepository:$ticketRepoA,
            auditLogger:     $auditLogger,
            clock:           $this->clock,
            eventDispatcher: $dispatcher,
        );

        $workflowServiceA->initializeApprovalsForTicket(
            ticketId:         701,
            type:             TicketType::SERVICE_REQUEST,
            requiresApproval: true,
            catalogItem:      $catalogItem,
            customFields:     ['target_ci' => 200, 'classification' => 'internal'],
        );

        // Verifikation Sub-Case A:
        // Schritt 1 wurde angelegt und sofort per Auto-Approval freigegeben!
        $this->assertCount(1, $insertedApprovals, 'Genau 1 Genehmigungsschritt angelegt (Schritt 2 übersprungen da Bedingung nicht zutrifft)');
        $this->assertSame(ApprovalStatus::APPROVED, $insertedApprovals[1]['status'], 'Schritt 1 ist Status APPROVED');
        $this->assertSame(44, $insertedApprovals[1]['approver_id'], 'Approver ID ist der Dataowner');
        $this->assertStringContains('Automatisch genehmigt', $approvalDecisions[1]['comment'] ?? '', 'Erklärender Auto-Approval-Kommentar hinterlegt');

        // Audit-Log für Auto-Approval
        $autoApproveLog = null;
        foreach ($recordedLogs as $log) {
            if ($log->action === 'ticket_approval_auto_approved') {
                $autoApproveLog = $log;
                break;
            }
        }
        $this->assertNotNull($autoApproveLog, 'Audit-Log ticket_approval_auto_approved wurde geschrieben');
        assert($autoApproveLog instanceof RecordAuditLogDto);
        $this->assertSame(44, $autoApproveLog->actorUserId, 'Audit-Log Actor ist der Dataowner/Requester');
        $this->assertCount(0, $dispatchedEvents, 'Kein Event für ausstehende Freigabe bei Auto-Approval gesendet');

        // --- SUB-CASE B: Requester (User 99) ist NICHT der Dataowner (Owner ist 44). ---
        // Classification ist 'confidential' -> Schritt 2 Bedingung ist erfüllt!
        $insertedApprovals = [];
        $approvalDecisions = [];
        $recordedLogs = [];
        $dispatchedEvents = [];

        $ticketB = $this->createTicket(
            id:            702,
            requesterId:   99,
            catalogItemId: 1,
            customFields:  ['target_ci' => 200, 'classification' => 'confidential'],
            impact:        Impact::HIGH,
            urgency:       Urgency::MEDIUM,
            priority:      Priority::P2_HIGH,
        );

        $ticketRepoB = new class($mockPdo, $ticketB) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $ticket) {}
            public function findById(int $id): ?Ticket { return $this->ticket; }
        };

        $workflowServiceB = new ApprovalWorkflowService(
            pdo:             $mockPdo,
            cmdbRepository:  $cmdbRepo,
            ticketRepository:$ticketRepoB,
            auditLogger:     $auditLogger,
            clock:           $this->clock,
            eventDispatcher: $dispatcher,
        );

        $workflowServiceB->initializeApprovalsForTicket(
            ticketId:         702,
            type:             TicketType::SERVICE_REQUEST,
            requiresApproval: true,
            catalogItem:      $catalogItem,
            customFields:     ['target_ci' => 200, 'classification' => 'confidential'],
        );

        // Verifikation Sub-Case B:
        // Beide Schritte angelegt, beide auf PENDING
        $this->assertCount(2, $insertedApprovals, 'Beide Workflow-Schritte wurden angelegt');
        $this->assertSame(ApprovalStatus::PENDING, $insertedApprovals[2]['status'], 'Schritt 1 steht auf PENDING');
        $this->assertSame(44, $insertedApprovals[2]['approver_id'], 'Schritt 1 ist Dataowner 44 zugewiesen');
        $this->assertSame(ApprovalStatus::PENDING, $insertedApprovals[3]['status'], 'Schritt 2 steht auf PENDING');
        $this->assertSame('management', $insertedApprovals[3]['role_slug'], 'Schritt 2 Rolle ist management');

        // ApprovalRequestedEvent wurde für die anstehende Freigabe ausgelöst
        $this->assertCount(2, $dispatchedEvents, 'ApprovalRequestedEvent für beide Schritte ausgelöst');
    }

    private function testDataownerCanDecideAssignedApproval(): void
    {
        $mockPdo = new MockDynamicWorkflowPdo();

        $approval = new TicketApproval(
            id:           50,
            ticketId:     888,
            stepNumber:   1,
            approverId:   44, // Zugewiesener Dataowner
            approverName: 'Dataowner User',
            roleSlug:     'dataowner',
            status:       ApprovalStatus::PENDING,
            comment:      null,
            decidedAt:    null,
            createdAt:    new DateTimeImmutable('2026-10-19 10:00:00'),
        );

        $ticket = $this->createTicket(
            id:          888,
            requesterId: 10,
        );

        $updatedDecisions = [];
        $cmdbRepo = new class($mockPdo, $approval, $updatedDecisions) extends CmdbRepository {
            public function __construct(PDO $pdo, private TicketApproval $appr, public array &$decisions) {}
            public function findApprovalById(int $id): ?TicketApproval { return $this->appr; }
            public function findApprovalsByTicketId(int $ticketId): array { return [$this->appr]; }
            public function updateApprovalDecision(
                int $approvalId,
                ApprovalStatus $status,
                ?string $comment,
                ?int $approverId,
                DateTimeImmutable $decidedAtUtc,
                ?int $decidedByUserId = null,
                bool $isOverride = false,
            ): void {
                $this->decisions[$approvalId] = [
                    'status'   => $status,
                    'comment'  => $comment,
                    'approver' => $approverId,
                ];
            }
        };

        $ticketRepo = new class($mockPdo, $ticket) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $ticket) {}
            public function findById(int $id): ?Ticket { return $this->ticket; }
            public function updateStatus(int $ticketId, TicketStatus $status, DateTimeImmutable $now): void {}
        };

        $auditRepo = new class($mockPdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                return 1;
            }
        };

        $workflowService = new ApprovalWorkflowService(
            pdo:             $mockPdo,
            cmdbRepository:  $cmdbRepo,
            ticketRepository:$ticketRepo,
            auditLogger:     new AuditLoggerService($auditRepo, $this->clock),
            clock:           $this->clock,
        );

        // Normaler Benutzer mit EMPLOYEE-Rolle, aber actorUserId = 44 (entspricht zugewiesenem Dataowner approverId)
        $dto = new DecideApprovalDto(
            approvalId:   50,
            decision:     ApprovalStatus::APPROVED,
            comment:      'Freigabe durch Dataowner erteilt.',
            userId:       44,
            userRoleSlug: 'employee',
        );

        $workflowService->decide($dto);

        $this->assertSame(1, $mockPdo->commitCalls, 'Transaction committed');
        $this->assertSame(ApprovalStatus::APPROVED, $updatedDecisions[50]['status'], 'Approval set to APPROVED');
        $this->assertSame('Freigabe durch Dataowner erteilt.', $updatedDecisions[50]['comment'], 'Comment stored');
    }

    private function testMigrationFileSyntaxAndIntegrity(): void
    {
        $migrationFile = dirname(__DIR__, 2) . '/database/migrations/024_extend_catalog_templates_and_workflows.sql';
        $this->assertTrue(file_exists($migrationFile), 'Migration 024 file exists');

        $sql = (string) file_get_contents($migrationFile);
        $this->assertStringContains('service_catalog_items', $sql, 'Migration targets service_catalog_items');
        $this->assertStringContains('workflow_definition', $sql, 'Migration adds workflow_definition');
        $this->assertFalse(str_contains(strtoupper($sql), 'ADD COLUMN IF NOT EXISTS'), 'Migration does not use invalid MySQL syntax ADD COLUMN IF NOT EXISTS');
        $this->assertStringContains('information_schema.columns', $sql, 'Migration uses idempotent information_schema check');
    }

    private function createTicket(
        int $id,
        int $requesterId,
        ?int $catalogItemId = null,
        ?array $customFields = null,
        Impact $impact = Impact::MEDIUM,
        Urgency $urgency = Urgency::MEDIUM,
        Priority $priority = Priority::P3_MEDIUM,
    ): Ticket {
        $now = new DateTimeImmutable('2026-10-19 10:00:00');
        return new Ticket(
            id:                  $id,
            ticketNumber:        "SR-2026-{$id}",
            type:                TicketType::SERVICE_REQUEST,
            catalogItemId:       $catalogItemId,
            catalogItemName:     'Catalog Item',
            requesterId:         $requesterId,
            requesterName:       'Test Requester',
            requesterDepartment: 'IT',
            assignedAgentId:     null,
            assignedAgentName:   null,
            masterTicketId:      null,
            title:               "Ticket {$id}",
            description:         "Description {$id}",
            category:            'software',
            status:              TicketStatus::NEW,
            impact:              $impact,
            urgency:             $urgency,
            priority:            $priority,
            customFields:        $customFields,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $now,
            updatedAt:           $now,
            serviceCenterId:     1,
        );
    }

    private function createCatalogItem(
        int $id,
        string $slug,
        string $name,
        string $category,
        string $description,
        array $formSchema,
        bool $requiresApproval = false,
        ?array $workflowDefinition = null,
    ): ServiceCatalogItem {
        return new ServiceCatalogItem(
            id:                        $id,
            slug:                      $slug,
            name:                      $name,
            category:                  $category,
            description:               $description,
            formSchema:                $formSchema,
            defaultImpact:             Impact::MEDIUM,
            defaultUrgency:            Urgency::MEDIUM,
            defaultPriority:           Priority::P3_MEDIUM,
            requiresApproval:          $requiresApproval,
            isActive:                  true,
            createdAt:                 new DateTimeImmutable('2026-10-19 10:00:00'),
            updatedAt:                 new DateTimeImmutable('2026-10-19 10:00:00'),
            templateType:              TicketType::SERVICE_REQUEST,
            defaultTitlePrefix:        null,
            defaultDescriptionTemplate: null,
            isPublic:                  true,
            sortOrder:                 1,
            defaultServiceCenterId:    1,
            keywords:                  null,
            isCsatEnabled:             false,
            workflowDefinition:        $workflowDefinition,
        );
    }

    // --- Assertions & Hilfsmethoden ---

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = var_export($expected, true);
            $actStr = var_export($actual, true);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Bedingung ist false)");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Bedingung ist true)");
        }
    }

    private function assertNotNull(mixed $val, string $message): void
    {
        $this->assertions++;
        if ($val === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }

    private function assertCount(int $expectedCount, array $array, string $message): void
    {
        $this->assertions++;
        $actualCount = count($array);
        if ($expectedCount !== $actualCount) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expectedCount}, Erhalten: {$actualCount})");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} ('{$needle}' nicht in '{$haystack}')");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new DynamicTemplatesCmdbWorkflowsTest())->runAll();
}
