<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveTicketTemplateDto;
use App\Enums\CustomFieldType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\ServiceCatalogItem;
use App\Repositories\AuditLogRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Services\ServiceCatalogValidator;
use App\Services\TemplateManagementService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockTemplatePdo')) {
    class MockTemplatePdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; return true; }
        public function commit(): bool { $this->commitCalls++; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; return true; }
        public function inTransaction(): bool { return false; }
    }
}

final class InMemoryServiceCatalogRepository extends ServiceCatalogRepository
{
    /** @var array<int, ServiceCatalogItem> */
    public array $items = [];
    /** @var array<int, bool> */
    public array $hasTickets = [];
    private int $autoIncrement = 1;

    public function __construct()
    {
        // Kein PDO-Aufruf
    }

    public function findAllForAdmin(?TicketType $type = null): array
    {
        $result = [];
        foreach ($this->items as $item) {
            if ($type === null || $item->templateType === $type) {
                $result[] = $item;
            }
        }
        return $result;
    }

    public function findActiveByType(TicketType $type, bool $onlyPublic = true): array
    {
        $result = [];
        foreach ($this->items as $item) {
            if ($item->isActive && $item->templateType === $type) {
                if ($onlyPublic && !$item->isPublic) {
                    continue;
                }
                $result[] = $item;
            }
        }
        return $result;
    }

    public function findById(int $id): ?ServiceCatalogItem
    {
        return $this->items[$id] ?? null;
    }

    public function findBySlug(string $slug): ?ServiceCatalogItem
    {
        foreach ($this->items as $item) {
            if ($item->slug === $slug) {
                return $item;
            }
        }
        return null;
    }

    public function insert(ServiceCatalogItem $item): int
    {
        $id = $this->autoIncrement++;
        $saved = new ServiceCatalogItem(
            id:                         $id,
            slug:                       $item->slug,
            name:                       $item->name,
            category:                   $item->category,
            description:                $item->description,
            formSchema:                 $item->formSchema,
            defaultImpact:              $item->defaultImpact,
            defaultUrgency:             $item->defaultUrgency,
            defaultPriority:            $item->defaultPriority,
            requiresApproval:           $item->requiresApproval,
            isActive:                   $item->isActive,
            createdAt:                  $item->createdAt,
            updatedAt:                  $item->updatedAt,
            templateType:               $item->templateType,
            defaultTitlePrefix:         $item->defaultTitlePrefix,
            defaultDescriptionTemplate: $item->defaultDescriptionTemplate,
            isPublic:                   $item->isPublic,
            sortOrder:                  $item->sortOrder,
            defaultServiceCenterId:     $item->defaultServiceCenterId,
            subtaskTemplates:           $item->subtaskTemplates,
        );
        $this->items[$id] = $saved;
        return $id;
    }

    public function update(ServiceCatalogItem $item): void
    {
        if (!isset($this->items[$item->id])) {
            throw new RuntimeException("Item {$item->id} does not exist.");
        }
        $this->items[$item->id] = $item;
    }

    public function toggleActive(int $id, bool $isActive, DateTimeImmutable $updatedAt): void
    {
        if (!isset($this->items[$id])) {
            throw new RuntimeException("Item {$id} does not exist.");
        }
        $cur = $this->items[$id];
        $this->items[$id] = new ServiceCatalogItem(
            id:                         $cur->id,
            slug:                       $cur->slug,
            name:                       $cur->name,
            category:                   $cur->category,
            description:                $cur->description,
            formSchema:                 $cur->formSchema,
            defaultImpact:              $cur->defaultImpact,
            defaultUrgency:             $cur->defaultUrgency,
            defaultPriority:            $cur->defaultPriority,
            requiresApproval:           $cur->requiresApproval,
            isActive:                   $isActive,
            createdAt:                  $cur->createdAt,
            updatedAt:                  $updatedAt,
            templateType:               $cur->templateType,
            defaultTitlePrefix:         $cur->defaultTitlePrefix,
            defaultDescriptionTemplate: $cur->defaultDescriptionTemplate,
            isPublic:                   $cur->isPublic,
            sortOrder:                  $cur->sortOrder,
            defaultServiceCenterId:     $cur->defaultServiceCenterId,
        );
    }

    public function delete(int $id): void
    {
        unset($this->items[$id]);
    }

    public function hasReferencedTickets(int $id): bool
    {
        return $this->hasTickets[$id] ?? false;
    }

    public function findDistinctCategories(): array
    {
        $cats = [];
        foreach ($this->items as $item) {
            $cats[$item->category] = true;
        }
        return array_keys($cats);
    }
}

final class InMemoryAuditLogRepository extends AuditLogRepository
{
    /** @var list<array{dto: RecordAuditLogDto, timestamp: DateTimeImmutable}> */
    public array $logs = [];

    public function __construct()
    {
        // Kein PDO-Aufruf
    }

    public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
    {
        $id = count($this->logs) + 1;
        $this->logs[] = [
            'id' => $id,
            'dto' => $dto,
            'timestamp' => $createdAtUtc,
        ];
        return $id;
    }
}

/**
 * Unit-Test-Suite für Feature F-001:
 * Vorlagen für Service- und Incident-Tickets über die WebGUI erstellen und verwalten.
 */
final class TemplateManagementTest
{
    private int $assertions = 0;
    private MockTemplatePdo $pdo;
    private ClockInterface $clock;
    private InMemoryServiceCatalogRepository $repository;
    private InMemoryAuditLogRepository $auditRepo;
    private TemplateManagementService $service;

    public function __construct()
    {
        $this->pdo = new MockTemplatePdo();
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-17 12:00:00');
            }
        };
        $this->repository = new InMemoryServiceCatalogRepository();
        $this->auditRepo = new InMemoryAuditLogRepository();
        $this->service = new TemplateManagementService(
            $this->pdo,
            $this->repository,
            $this->auditRepo,
            $this->clock
        );
    }

    public function runAll(): void
    {
        $this->testCustomFieldTypeEnum();
        $this->testCustomFieldDefinitionDto();
        $this->testServiceCatalogValidatorWithCustomFields();
        $this->testCreateIncidentTemplate();
        $this->testCreateServiceRequestTemplateWithFields();
        $this->testCreateTemplateSlugValidationAndCollision();
        $this->testUpdateTemplate();
        $this->testToggleActiveTemplate();
        $this->testDeleteTemplateWithForeignTicketsBlocked();
        $this->testDeleteTemplateWithoutForeignTicketsAllowed();
        $this->testTemplateSubtaskTemplatesAndServiceCenter();

        echo "[OK] TemplateManagementTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testCustomFieldTypeEnum(): void
    {
        $this->assertSame('text', CustomFieldType::TEXT->value, 'TEXT value');
        $this->assertSame('textarea', CustomFieldType::TEXTAREA->value, 'TEXTAREA value');
        $this->assertSame('number', CustomFieldType::NUMBER->value, 'NUMBER value');
        $this->assertSame('select', CustomFieldType::SELECT->value, 'SELECT value');
        $this->assertSame('date', CustomFieldType::DATE->value, 'DATE value');
        $this->assertSame('checkbox', CustomFieldType::CHECKBOX->value, 'CHECKBOX value');

        $this->assertSame('Einzeiliger Text', CustomFieldType::TEXT->label(), 'TEXT label');
        $this->assertSame('Kontrollkästchen', CustomFieldType::CHECKBOX->label(), 'CHECKBOX label');
        $this->assertSame('checkbox', CustomFieldType::CHECKBOX->inputType(), 'CHECKBOX input type');
        $this->assertSame('number', CustomFieldType::NUMBER->inputType(), 'NUMBER input type');
    }

    private function testCustomFieldDefinitionDto(): void
    {
        $field = CustomFieldDefinitionDto::fromArray([
            'name' => 'vpn_gateway',
            'type' => 'select',
            'label' => 'VPN Gateway Standort',
            'required' => true,
            'placeholder' => '',
            'options' => ['Frankfurt', 'München', 'Berlin'],
        ]);

        $this->assertSame('vpn_gateway', $field->key, 'Field key normalized');
        $this->assertSame(CustomFieldType::SELECT, $field->type, 'Field type');
        $this->assertTrue($field->required, 'Field required');
        $this->assertSame(['Frankfurt', 'München', 'Berlin'], $field->options, 'Field options');

        $arr = $field->toArray();
        $this->assertSame('vpn_gateway', $arr['name'], 'Array name');
        $this->assertSame('vpn_gateway', $arr['key'], 'Array key');
        $this->assertSame('select', $arr['type'], 'Array type');

        // Test empty key throws InvalidArgumentException
        $exceptionThrown = false;
        try {
            CustomFieldDefinitionDto::fromArray([
                'key' => '   ',
                'type' => 'text',
                'label' => 'Test',
            ]);
        } catch (\InvalidArgumentException) {
            $exceptionThrown = true;
        }
        $this->assertTrue($exceptionThrown, 'Empty field key rejected');
    }

    private function testServiceCatalogValidatorWithCustomFields(): void
    {
        $validator = new ServiceCatalogValidator();
        $schema = [
            [
                'name' => 'accept_policy',
                'type' => 'checkbox',
                'label' => 'Ich stimme den Richtlinien zu',
                'required' => true,
            ],
            [
                'name' => 'license_count',
                'type' => 'number',
                'label' => 'Anzahl Lizenzen',
                'required' => true,
                'min' => 1,
                'max' => 10,
            ],
            [
                'name' => 'environment',
                'type' => 'select',
                'label' => 'Zielumgebung',
                'required' => true,
                'options' => ['dev', 'stage', 'prod'],
            ],
        ];

        $catalogItem = new ServiceCatalogItem(
            id:                         1,
            slug:                       'test-item',
            name:                       'Test Item',
            category:                   'IT',
            description:                'Test',
            formSchema:                 $schema,
            defaultImpact:              Impact::LOW,
            defaultUrgency:             Urgency::LOW,
            defaultPriority:            Priority::P4_LOW,
            requiresApproval:           false,
            isActive:                   true,
            createdAt:                  new DateTimeImmutable('2026-10-17 12:00:00'),
            updatedAt:                  new DateTimeImmutable('2026-10-17 12:00:00'),
            templateType:               TicketType::SERVICE_REQUEST,
            defaultTitlePrefix:         null,
            defaultDescriptionTemplate: null,
            isPublic:                   true,
            sortOrder:                  0,
            defaultServiceCenterId:     null,
        );

        // Valid data
        $validated = $validator->validateAndNormalize($catalogItem, [
            'accept_policy' => '1',
            'license_count' => '5',
            'environment' => 'prod',
        ]);
        $this->assertTrue($validated['accept_policy'], 'Checkbox parsed to boolean true');
        $this->assertSame(5.0, $validated['license_count'], 'Number parsed to float');
        $this->assertSame('prod', $validated['environment'], 'Select value matches');

        // Invalid: missing required checkbox
        $failed = false;
        try {
            $validator->validateAndNormalize($catalogItem, [
                'license_count' => '5',
                'environment' => 'prod',
            ]);
        } catch (ValidationException) {
            $failed = true;
        }
        $this->assertTrue($failed, 'Missing required checkbox rejected');

        // Invalid: number exceeds max
        $maxFailed = false;
        try {
            $validator->validateAndNormalize($catalogItem, [
                'accept_policy' => '1',
                'license_count' => '99',
                'environment' => 'prod',
            ]);
        } catch (ValidationException) {
            $maxFailed = true;
        }
        $this->assertTrue($maxFailed, 'Number exceeding max rejected');

        // Invalid: invalid select option
        $selectFailed = false;
        try {
            $validator->validateAndNormalize($catalogItem, [
                'accept_policy' => '1',
                'license_count' => '2',
                'environment' => 'hacker_env',
            ]);
        } catch (ValidationException) {
            $selectFailed = true;
        }
        $this->assertTrue($selectFailed, 'Invalid select option rejected');
    }

    private function testCreateIncidentTemplate(): void
    {
        $dto = new SaveTicketTemplateDto(
            templateType:               TicketType::INCIDENT,
            name:                       'VPN Verbindungsabbruch',
            slug:                       'vpn-verbindungsabbruch',
            category:                   'Netzwerk & VPN',
            description:                'Standardvorlage bei VPN-Verbindungsabbrüchen im Homeoffice.',
            defaultImpact:              Impact::HIGH,
            defaultUrgency:             Urgency::CRITICAL,
            requiresApproval:           false,
            isPublic:                   true,
            sortOrder:                  10,
            defaultTitlePrefix:         '[Störung] VPN: ',
            defaultDescriptionTemplate: "1. Welcher Fehlercode tritt auf?\n2. Ist der Heimrouter erreichbar?",
            defaultServiceCenterId:     null,
            fields:                     [],
        );

        $created = $this->service->createTemplate($dto, actorUserId: 1, ipAddress: '127.0.0.1');

        $this->assertSame('vpn-verbindungsabbruch', $created->slug, 'Slug saved correctly');
        $this->assertSame(TicketType::INCIDENT, $created->templateType, 'TemplateType is INCIDENT');
        $this->assertSame(Priority::P1_CRITICAL, $created->defaultPriority, 'Auto priority matrix: HIGH x CRITICAL => P1');
        $this->assertSame('[Störung] VPN: ', $created->defaultTitlePrefix, 'Title prefix preserved with trailing space');
        $this->assertTrue($created->isActive, 'New template is active by default');

        // Verify Audit Log was recorded
        $this->assertSame(1, count($this->auditRepo->logs), '1 audit log entry written');
        $log = $this->auditRepo->logs[0];
        $this->assertSame('ticket_template', $log['dto']->entityType, 'Audit entity type');
        $this->assertSame('created', $log['dto']->action, 'Audit action');
        $this->assertSame(1, $log['dto']->actorUserId, 'Audit actor user ID');
    }

    private function testCreateServiceRequestTemplateWithFields(): void
    {
        $dto = new SaveTicketTemplateDto(
            templateType:               TicketType::SERVICE_REQUEST,
            name:                       'Neuer Laptop Arbeitsplatz',
            slug:                       '', // Soll automatisch generiert werden
            category:                   'Hardware & Arbeitsplatz',
            description:                'Bereitstellung eines Standard-Notebooks für neue Mitarbeiter.',
            defaultImpact:              Impact::LOW,
            defaultUrgency:             Urgency::LOW,
            requiresApproval:           true,
            isPublic:                   true,
            sortOrder:                  20,
            defaultTitlePrefix:         'Hardware-Bestellung: Laptop für ',
            defaultDescriptionTemplate: 'Kostenstelle und Abteilung angeben.',
            defaultServiceCenterId:     null,
            fields:                     [
                new CustomFieldDefinitionDto(
                    key: 'device_model',
                    label: 'Modellreihe',
                    type: CustomFieldType::SELECT,
                    required: true,
                    options: ['ThinkPad T14', 'MacBook Pro 14'],
                    placeholder: '',
                ),
                new CustomFieldDefinitionDto(
                    key: 'include_docking',
                    label: 'Dockingstation inkludieren',
                    type: CustomFieldType::CHECKBOX,
                    required: false,
                    options: [],
                    placeholder: '',
                ),
            ],
        );

        $created = $this->service->createTemplate($dto, actorUserId: 2);

        $this->assertSame('neuer-laptop-arbeitsplatz', $created->slug, 'Auto-generated slug');
        $this->assertSame(TicketType::SERVICE_REQUEST, $created->templateType, 'TemplateType is SERVICE_REQUEST');
        $this->assertSame(Priority::P4_LOW, $created->defaultPriority, 'Priority LOW x LOW => P4');
        $this->assertTrue($created->requiresApproval, 'Requires approval is true');
        $this->assertSame(2, count($created->formSchema), 'Two form schema fields preserved');
    }

    private function testCreateTemplateSlugValidationAndCollision(): void
    {
        // Duplicate slug collision
        $dto1 = new SaveTicketTemplateDto(
            templateType: TicketType::INCIDENT,
            name: 'WLAN Störung Campus',
            slug: 'wlan-stoerung',
            category: 'Netzwerk',
            description: 'WLAN Probleme',
            defaultImpact: Impact::MEDIUM,
            defaultUrgency: Urgency::MEDIUM,
            requiresApproval: false,
            isPublic: true,
            sortOrder: 0,
            defaultTitlePrefix: null,
            defaultDescriptionTemplate: null,
            defaultServiceCenterId: null,
            fields: [],
        );
        $this->service->createTemplate($dto1, actorUserId: 1);

        $collisionThrown = false;
        try {
            $dto2 = new SaveTicketTemplateDto(
                templateType: TicketType::INCIDENT,
                name: 'WLAN Störung Zweigstelle',
                slug: 'wlan-stoerung',
                category: 'Netzwerk',
                description: 'WLAN Probleme',
                defaultImpact: Impact::LOW,
                defaultUrgency: Urgency::LOW,
                requiresApproval: false,
                isPublic: true,
                sortOrder: 0,
                defaultTitlePrefix: null,
                defaultDescriptionTemplate: null,
                defaultServiceCenterId: null,
                fields: [],
            );
            $this->service->createTemplate($dto2, actorUserId: 1);
        } catch (ConflictException) {
            $collisionThrown = true;
        }
        $this->assertTrue($collisionThrown, 'Duplicate slug triggers ConflictException');

        // Invalid slug format
        $invalidSlugThrown = false;
        try {
            $dtoInvalid = new SaveTicketTemplateDto(
                templateType: TicketType::INCIDENT,
                name: 'Ungültiger Slug Test',
                slug: 'Ungültiger Slug mit Leerzeichen!',
                category: 'Netzwerk',
                description: 'Test',
                defaultImpact: Impact::LOW,
                defaultUrgency: Urgency::LOW,
                requiresApproval: false,
                isPublic: true,
                sortOrder: 0,
                defaultTitlePrefix: null,
                defaultDescriptionTemplate: null,
                defaultServiceCenterId: null,
                fields: [],
            );
            $this->service->createTemplate($dtoInvalid, actorUserId: 1);
        } catch (ValidationException) {
            $invalidSlugThrown = true;
        }
        $this->assertTrue($invalidSlugThrown, 'Invalid slug format triggers ValidationException');
    }

    private function testUpdateTemplate(): void
    {
        $dto = new SaveTicketTemplateDto(
            templateType: TicketType::INCIDENT,
            name: 'Drucker offline',
            slug: 'drucker-offline',
            category: 'Peripherie',
            description: 'Drucker nicht erreichbar',
            defaultImpact: Impact::LOW,
            defaultUrgency: Urgency::LOW,
            requiresApproval: false,
            isPublic: true,
            sortOrder: 5,
            defaultTitlePrefix: '[Drucker] ',
            defaultDescriptionTemplate: 'Welche IP hat der Drucker?',
            defaultServiceCenterId: null,
            fields: [],
        );
        $created = $this->service->createTemplate($dto, actorUserId: 1);

        $updateDto = new SaveTicketTemplateDto(
            templateType: TicketType::INCIDENT,
            name: 'Drucker offline oder Papierstau',
            slug: 'drucker-offline',
            category: 'Peripherie',
            description: 'Drucker nicht erreichbar oder Papierstau',
            defaultImpact: Impact::MEDIUM,
            defaultUrgency: Urgency::HIGH,
            requiresApproval: false,
            isPublic: true,
            sortOrder: 6,
            defaultTitlePrefix: '[Drucker/Kopierer] ',
            defaultDescriptionTemplate: 'IP und Gerätestandort angeben.',
            defaultServiceCenterId: null,
            fields: [],
        );

        $updated = $this->service->updateTemplate($created->id, $updateDto, actorUserId: 1);

        $this->assertSame('Drucker offline oder Papierstau', $updated->name, 'Name updated');
        $this->assertSame(Priority::P2_HIGH, $updated->defaultPriority, 'Priority updated to P2 (MEDIUM x HIGH)');
        $this->assertSame(6, $updated->sortOrder, 'Sort order updated');

        // Check audit log for 'updated'
        $lastLog = end($this->auditRepo->logs);
        $this->assertSame('updated', $lastLog['dto']->action, 'Audit action is updated');
        $this->assertSame($created->id, $lastLog['dto']->entityId, 'Audit entity ID matches');
    }

    private function testToggleActiveTemplate(): void
    {
        $dto = new SaveTicketTemplateDto(
            templateType: TicketType::SERVICE_REQUEST,
            name: 'Gast WLAN Token',
            slug: 'gast-wlan-token',
            category: 'Netzwerk',
            description: 'WLAN Gastzugang',
            defaultImpact: Impact::LOW,
            defaultUrgency: Urgency::LOW,
            requiresApproval: false,
            isPublic: true,
            sortOrder: 0,
            defaultTitlePrefix: null,
            defaultDescriptionTemplate: null,
            defaultServiceCenterId: null,
            fields: [],
        );
        $created = $this->service->createTemplate($dto, actorUserId: 1);
        $this->assertTrue($created->isActive, 'Initially active');

        $toggled = $this->service->toggleActive($created->id, actorUserId: 1);
        $this->assertFalse($toggled->isActive, 'Toggled to inactive');

        // Check audit log
        $lastLog = end($this->auditRepo->logs);
        $this->assertSame('status_changed', $lastLog['dto']->action, 'Audit action is status_changed');
        $this->assertSame(false, $lastLog['dto']->newValues['is_active'], 'New value is false');

        $toggledBack = $this->service->toggleActive($created->id, actorUserId: 1);
        $this->assertTrue($toggledBack->isActive, 'Toggled back to active');
    }

    private function testDeleteTemplateWithForeignTicketsBlocked(): void
    {
        $dto = new SaveTicketTemplateDto(
            templateType: TicketType::INCIDENT,
            name: 'SAP Login gesperrt',
            slug: 'sap-login-gesperrt',
            category: 'ERP & SAP',
            description: 'Benutzerkonto entsperren',
            defaultImpact: Impact::MEDIUM,
            defaultUrgency: Urgency::HIGH,
            requiresApproval: false,
            isPublic: true,
            sortOrder: 0,
            defaultTitlePrefix: null,
            defaultDescriptionTemplate: null,
            defaultServiceCenterId: null,
            fields: [],
        );
        $created = $this->service->createTemplate($dto, actorUserId: 1);

        // Mark that there are tickets referencing this template
        $this->repository->hasTickets[$created->id] = true;

        $blocked = false;
        try {
            $this->service->deleteTemplate($created->id, actorUserId: 1);
        } catch (ConflictException $e) {
            $blocked = true;
            $this->assertTrue(str_contains($e->getMessage(), 'referenziert'), 'Conflict message mentions referenced tickets');
        }
        $this->assertTrue($blocked, 'Delete blocked when tickets exist');
        $this->assertNotNull($this->service->findTemplateById($created->id), 'Item still exists in repository');
    }

    private function testDeleteTemplateWithoutForeignTicketsAllowed(): void
    {
        $dto = new SaveTicketTemplateDto(
            templateType: TicketType::INCIDENT,
            name: 'Temporäre Testvorlage',
            slug: 'temporaere-testvorlage',
            category: 'Test',
            description: 'Wird gleich gelöscht',
            defaultImpact: Impact::LOW,
            defaultUrgency: Urgency::LOW,
            requiresApproval: false,
            isPublic: true,
            sortOrder: 0,
            defaultTitlePrefix: null,
            defaultDescriptionTemplate: null,
            defaultServiceCenterId: null,
            fields: [],
        );
        $created = $this->service->createTemplate($dto, actorUserId: 1);

        $this->repository->hasTickets[$created->id] = false;
        $this->service->deleteTemplate($created->id, actorUserId: 1);

        $this->assertNull($this->service->findTemplateById($created->id), 'Item deleted from repository');

        // Check audit log for 'deleted'
        $lastLog = end($this->auditRepo->logs);
        $this->assertSame('deleted', $lastLog['dto']->action, 'Audit action is deleted');
        $this->assertSame($created->id, $lastLog['dto']->entityId, 'Audit entity ID matches');
    }

    private function testTemplateSubtaskTemplatesAndServiceCenter(): void
    {
        $dto = new SaveTicketTemplateDto(
            templateType:           TicketType::SERVICE_REQUEST,
            name:                   'Neuer Mitarbeiter Onboarding',
            slug:                   'onboarding-subtasks',
            category:               'Personal & IT',
            description:            'Onboarding Vorlage mit automatischen Teilaufgaben',
            defaultImpact:          Impact::LOW,
            defaultUrgency:         Urgency::MEDIUM,
            defaultServiceCenterId: 2,
            subtaskTemplates: [
                ['title' => 'AD-Konto erstellen', 'assigned_group' => 'IT-Infrastruktur'],
                ['title' => 'Laptop bereitstellen', 'assigned_group' => '1st-Level Support'],
            ],
        );

        $created = $this->service->createTemplate($dto, actorUserId: 1);
        $this->assertSame(2, $created->defaultServiceCenterId, 'Service-Center ID saved');
        $this->assertSame(2, count($created->subtaskTemplates), 'Subtasks count');
        $this->assertSame('AD-Konto erstellen', $created->subtaskTemplates[0]['title'], 'Subtask title 1');
        $this->assertSame('IT-Infrastruktur', $created->subtaskTemplates[0]['assigned_group'], 'Subtask group 1');

        // Update subtasks & Service Center
        $updateDto = new SaveTicketTemplateDto(
            templateType:           TicketType::SERVICE_REQUEST,
            name:                   'Neuer Mitarbeiter Onboarding',
            slug:                   'onboarding-subtasks',
            category:               'Personal & IT',
            description:            'Onboarding Vorlage mit aktualisierten Teilaufgaben',
            defaultImpact:          Impact::LOW,
            defaultUrgency:         Urgency::MEDIUM,
            defaultServiceCenterId: 3,
            subtaskTemplates: [
                ['title' => 'Badge codieren', 'assigned_group' => 'Facility'],
            ],
        );

        $updated = $this->service->updateTemplate($created->id, $updateDto, actorUserId: 1);
        $this->assertSame(3, $updated->defaultServiceCenterId, 'Updated Service-Center ID');
        $this->assertSame(1, count($updated->subtaskTemplates), 'Updated subtasks count');
        $this->assertSame('Badge codieren', $updated->subtaskTemplates[0]['title'], 'Updated subtask title');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet: %s, Erhalten: %s)",
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet: null, Erhalten: %s)",
                $message,
                var_export($actual, true)
            ));
        }
    }

    private function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new TemplateManagementTest())->runAll();
}
