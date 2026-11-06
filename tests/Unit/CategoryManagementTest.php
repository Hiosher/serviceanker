<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCategoryDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\TicketCategory;
use App\Repositories\TicketCategoryRepository;
use App\Services\AuditLoggerService;
use App\Services\CategoryService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockCategoryPdo')) {
    final class MockCategoryPdo extends PDO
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

if (!class_exists('Tests\Unit\InMemoryTicketCategoryRepository')) {
    final class InMemoryTicketCategoryRepository extends TicketCategoryRepository
    {
        /** @var array<int, TicketCategory> */
        public array $categories = [];
        /** @var array<int, list<int>> */
        public array $categoryCenters = [];
        private int $nextId = 1;

        public function __construct()
        {
            // Kein PDO-Aufruf
        }

        public function findById(int $id): ?TicketCategory
        {
            if (!isset($this->categories[$id])) {
                return null;
            }

            $cat = $this->categories[$id];
            $scIds = $this->categoryCenters[$id] ?? [];

            return new TicketCategory(
                id: $cat->id,
                name: $cat->name,
                slug: $cat->slug,
                description: $cat->description,
                icon: $cat->icon,
                color: $cat->color,
                isGlobal: $cat->isGlobal,
                appliesToTickets: $cat->appliesToTickets,
                appliesToKb: $cat->appliesToKb,
                isActive: $cat->isActive,
                sortOrder: $cat->sortOrder,
                createdAt: $cat->createdAt,
                updatedAt: $cat->updatedAt,
                serviceCenterIds: $scIds,
                serviceCenterNames: array_map(fn($cid) => "Center #{$cid}", $scIds),
            );
        }

        public function findBySlug(string $slug, ?int $excludeId = null): ?TicketCategory
        {
            foreach ($this->categories as $id => $cat) {
                if ($excludeId !== null && $id === $excludeId) {
                    continue;
                }
                if ($cat->slug === $slug) {
                    return $this->findById($id);
                }
            }
            return null;
        }

        public function findAll(
            ?int $serviceCenterId = null,
            ?string $scope = null,
            ?string $searchQuery = null,
            bool $onlyActive = false
        ): array {
            $result = [];
            foreach ($this->categories as $id => $cat) {
                if ($onlyActive && !$cat->isActive) {
                    continue;
                }
                if ($scope === 'tickets' && !$cat->appliesToTickets) {
                    continue;
                }
                if ($scope === 'kb' && !$cat->appliesToKb) {
                    continue;
                }
                if ($searchQuery !== null && $searchQuery !== '') {
                    $q = strtolower($searchQuery);
                    if (!str_contains(strtolower($cat->name), $q) && !str_contains(strtolower($cat->slug), $q)) {
                        continue;
                    }
                }
                if ($serviceCenterId !== null) {
                    $scIds = $this->categoryCenters[$id] ?? [];
                    if (!$cat->isGlobal && !in_array($serviceCenterId, $scIds, true)) {
                        continue;
                    }
                }

                $full = $this->findById($id);
                if ($full !== null) {
                    $result[] = $full;
                }
            }

            usort($result, fn($a, $b) => $a->sortOrder <=> $b->sortOrder ?: strcmp($a->name, $b->name));
            return $result;
        }

        public function insert(SaveCategoryDto $dto): int
        {
            $id = $this->nextId++;
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

            $this->categories[$id] = new TicketCategory(
                id: $id,
                name: $dto->name,
                slug: $dto->slug,
                description: $dto->description,
                icon: $dto->icon,
                color: $dto->color,
                isGlobal: $dto->isGlobal,
                appliesToTickets: $dto->appliesToTickets,
                appliesToKb: $dto->appliesToKb,
                isActive: $dto->isActive,
                sortOrder: $dto->sortOrder,
                createdAt: $now,
                updatedAt: $now,
                serviceCenterIds: $dto->isGlobal ? [] : $dto->serviceCenterIds,
            );

            $this->categoryCenters[$id] = $dto->isGlobal ? [] : $dto->serviceCenterIds;

            return $id;
        }

        public function update(int $id, SaveCategoryDto $dto): bool
        {
            if (!isset($this->categories[$id])) {
                return false;
            }

            $existing = $this->categories[$id];
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

            $this->categories[$id] = new TicketCategory(
                id: $id,
                name: $dto->name,
                slug: $dto->slug,
                description: $dto->description,
                icon: $dto->icon,
                color: $dto->color,
                isGlobal: $dto->isGlobal,
                appliesToTickets: $dto->appliesToTickets,
                appliesToKb: $dto->appliesToKb,
                isActive: $dto->isActive,
                sortOrder: $dto->sortOrder,
                createdAt: $existing->createdAt,
                updatedAt: $now,
                serviceCenterIds: $dto->isGlobal ? [] : $dto->serviceCenterIds,
            );

            $this->categoryCenters[$id] = $dto->isGlobal ? [] : $dto->serviceCenterIds;

            return true;
        }

        public function toggleActive(int $id): bool
        {
            if (!isset($this->categories[$id])) {
                return false;
            }

            $cat = $this->categories[$id];
            $this->categories[$id] = new TicketCategory(
                id: $cat->id,
                name: $cat->name,
                slug: $cat->slug,
                description: $cat->description,
                icon: $cat->icon,
                color: $cat->color,
                isGlobal: $cat->isGlobal,
                appliesToTickets: $cat->appliesToTickets,
                appliesToKb: $cat->appliesToKb,
                isActive: !$cat->isActive,
                sortOrder: $cat->sortOrder,
                createdAt: $cat->createdAt,
                updatedAt: new DateTimeImmutable('now', new DateTimeZone('UTC')),
                serviceCenterIds: $cat->serviceCenterIds,
            );

            return true;
        }

        public function delete(int $id): bool
        {
            if (!isset($this->categories[$id])) {
                return false;
            }
            unset($this->categories[$id], $this->categoryCenters[$id]);
            return true;
        }
    }
}

if (!class_exists('Tests\Unit\MockCategoryAuditRepo')) {
    final class MockCategoryAuditRepo extends \App\Repositories\AuditLogRepository
    {
        /** @var list<RecordAuditLogDto> */
        public array $logs = [];

        public function __construct() {}

        public function insert(RecordAuditLogDto $dto, \DateTimeImmutable $createdAtUtc): int
        {
            $this->logs[] = $dto;
            return count($this->logs);
        }
    }
}

final class CategoryManagementTest
{
    private int $assertionCount = 0;

    public function runAll(): void
    {
        $this->testModelCreationAndAvailability();
        $this->testCreateCategoryValidationAndSlugGeneration();
        $this->testCreateCategoryWithServiceCenterMapping();
        $this->testServiceCenterFilteringLogic();
        $this->testUpdateCategoryAndAuditTrail();
        $this->testToggleActiveAndSoftDisable();
        $this->testDeleteCategory();

        echo "✅ [OK] CategoryManagementTest: Alle {$this->assertionCount} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertionCount++;
        if (!$condition) {
            throw new \RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testModelCreationAndAvailability(): void
    {
        $now = new DateTimeImmutable();
        $catGlobal = new TicketCategory(
            id: 1,
            name: 'Allgemeine Anfrage',
            slug: 'general',
            description: 'Test',
            icon: 'help-circle',
            color: 'slate',
            isGlobal: true,
            appliesToTickets: true,
            appliesToKb: true,
            isActive: true,
            sortOrder: 10,
            createdAt: $now,
            updatedAt: $now,
            serviceCenterIds: [],
        );

        $this->assert($catGlobal->isAvailableForServiceCenter(1), 'Globale Kategorie muss für Center 1 verfügbar sein');
        $this->assert($catGlobal->isAvailableForServiceCenter(2), 'Globale Kategorie muss für Center 2 verfügbar sein');
        $this->assert($catGlobal->isAvailableForServiceCenter(null), 'Globale Kategorie ist auch ohne Center verfügbar');

        $catSpecific = new TicketCategory(
            id: 2,
            name: 'Hardware & Clients',
            slug: 'hardware-clients',
            description: null,
            icon: 'device-laptop',
            color: 'blue',
            isGlobal: false,
            appliesToTickets: true,
            appliesToKb: false,
            isActive: true,
            sortOrder: 20,
            createdAt: $now,
            updatedAt: $now,
            serviceCenterIds: [1, 2],
        );

        $this->assert($catSpecific->isAvailableForServiceCenter(1), 'Kategorie muss für Center 1 verfügbar sein');
        $this->assert($catSpecific->isAvailableForServiceCenter(2), 'Kategorie muss für Center 2 verfügbar sein');
        $this->assert(!$catSpecific->isAvailableForServiceCenter(3), 'Kategorie darf NICHT für Center 3 verfügbar sein');
        $this->assert(!$catSpecific->isAvailableForServiceCenter(null), 'Spezifische Kategorie ist ohne Center nicht verfügbar');

        $arr = $catSpecific->toArray();
        $this->assert($arr['slug'] === 'hardware-clients', 'toArray muss slug korrekt abbilden');
        $this->assert($arr['service_center_ids'] === [1, 2], 'toArray muss service_center_ids enthalten');
    }

    private function testCreateCategoryValidationAndSlugGeneration(): void
    {
        $pdo = new MockCategoryPdo();
        $repo = new InMemoryTicketCategoryRepository();
        $auditRepo = new MockCategoryAuditRepo();
        $audit = new AuditLoggerService($auditRepo, new \App\Core\SystemClock());
        $service = new CategoryService($pdo, $repo, $audit);

        // 1. Validierung: Leerer Name
        try {
            $service->createCategory(new SaveCategoryDto(name: '   ', slug: 'test'));
            $this->assert(false, 'Leerer Name hätte ValidationException werfen müssen');
        } catch (ValidationException $e) {
            $this->assert(str_contains($e->getMessage(), 'Der Name der Kategorie darf nicht leer sein'), 'Richtige Fehlermeldung');
        }

        // 2. Validierung: Nicht-global ohne Service-Center
        try {
            $service->createCategory(new SaveCategoryDto(name: 'Netzwerk', slug: 'network', isGlobal: false, serviceCenterIds: []));
            $this->assert(false, 'Nicht-global ohne Center hätte Exception werfen müssen');
        } catch (ValidationException $e) {
            $this->assert(str_contains($e->getMessage(), 'mindestens einem Service-Center zugewiesen werden'), 'Center-Validierung');
        }

        // 3. Automatische Slug-Generierung aus Name
        $cat = $service->createCategory(new SaveCategoryDto(
            name: 'Netzwerk & WLAN Überwachung',
            slug: '',
            isGlobal: true
        ));

        $this->assert($cat->slug === 'netzwerk-and-wlan-ueberwachung', 'Slug wurde korrekt aus Name generiert: ' . $cat->slug);
        $this->assert($cat->isGlobal === true, 'Kategorie ist global');
        $this->assert(count($auditRepo->logs) === 1, 'Audit-Log für Erstellung wurde erfasst');
        $this->assert($auditRepo->logs[0]->action === 'category_created', 'Action category_created protokolliert');
    }

    private function testCreateCategoryWithServiceCenterMapping(): void
    {
        $pdo = new MockCategoryPdo();
        $repo = new InMemoryTicketCategoryRepository();
        $auditRepo = new MockCategoryAuditRepo();
        $audit = new AuditLoggerService($auditRepo, new \App\Core\SystemClock());
        $service = new CategoryService($pdo, $repo, $audit);

        $cat = $service->createCategory(new SaveCategoryDto(
            name: 'Arbeitsplatz & Ergonomie',
            slug: 'workplace-ergonomics',
            description: 'Möbel und IT-Equipment',
            icon: 'chair',
            color: 'amber',
            isGlobal: false,
            serviceCenterIds: [1, 2] // IT und Orga teilen sich die Kategorie
        ), actorUserId: 42);

        $this->assert($cat->id > 0, 'Kategorie ID vergeben');
        $this->assert($cat->serviceCenterIds === [1, 2], 'Service Center IDs 1 und 2 verknüpft');
        $this->assert(!$cat->isGlobal, 'Kategorie ist nicht global');
    }

    private function testServiceCenterFilteringLogic(): void
    {
        $pdo = new MockCategoryPdo();
        $repo = new InMemoryTicketCategoryRepository();
        $service = new CategoryService($pdo, $repo);

        // Global
        $service->createCategory(new SaveCategoryDto(name: 'Allgemein', slug: 'general', isGlobal: true, appliesToTickets: true, appliesToKb: true));

        // IT (Center 1)
        $service->createCategory(new SaveCategoryDto(name: 'Hardware IT', slug: 'hw-it', isGlobal: false, serviceCenterIds: [1], appliesToTickets: true, appliesToKb: false));

        // HR (Center 3)
        $service->createCategory(new SaveCategoryDto(name: 'Gehalt HR', slug: 'salary-hr', isGlobal: false, serviceCenterIds: [3], appliesToTickets: true, appliesToKb: true));

        // Shared IT + HR (Center 1 und 3)
        $service->createCategory(new SaveCategoryDto(name: 'Onboarding Mitarbeiter', slug: 'onboarding', isGlobal: false, serviceCenterIds: [1, 3], appliesToTickets: true, appliesToKb: true));

        // 1. Kategorien für Center 1 (IT)
        $itCats = $service->getCategoriesForServiceCenter(1);
        $itSlugs = array_map(fn($c) => $c->slug, $itCats);
        $this->assert(in_array('general', $itSlugs, true), 'Global muss in IT-Center enthalten sein');
        $this->assert(in_array('hw-it', $itSlugs, true), 'hw-it muss in IT-Center enthalten sein');
        $this->assert(in_array('onboarding', $itSlugs, true), 'onboarding muss in IT-Center enthalten sein');
        $this->assert(!in_array('salary-hr', $itSlugs, true), 'salary-hr darf NICHT in IT-Center enthalten sein');

        // 2. Kategorien für Center 3 (HR)
        $hrCats = $service->getCategoriesForServiceCenter(3);
        $hrSlugs = array_map(fn($c) => $c->slug, $hrCats);
        $this->assert(in_array('general', $hrSlugs, true), 'Global muss in HR-Center enthalten sein');
        $this->assert(in_array('salary-hr', $hrSlugs, true), 'salary-hr muss in HR-Center enthalten sein');
        $this->assert(in_array('onboarding', $hrSlugs, true), 'onboarding muss in HR-Center enthalten sein');
        $this->assert(!in_array('hw-it', $hrSlugs, true), 'hw-it darf NICHT in HR-Center enthalten sein');

        // 3. Scope-Filterung KB
        $itKbCats = $service->getCategoriesForServiceCenter(1, scope: 'kb');
        $itKbSlugs = array_map(fn($c) => $c->slug, $itKbCats);
        $this->assert(in_array('general', $itKbSlugs, true), 'Global KB');
        $this->assert(!in_array('hw-it', $itKbSlugs, true), 'hw-it hat appliesToKb=false und darf nicht in KB erscheinen');
    }

    private function testUpdateCategoryAndAuditTrail(): void
    {
        $pdo = new MockCategoryPdo();
        $repo = new InMemoryTicketCategoryRepository();
        $auditRepo = new MockCategoryAuditRepo();
        $audit = new AuditLoggerService($auditRepo, new \App\Core\SystemClock());
        $service = new CategoryService($pdo, $repo, $audit);

        $cat = $service->createCategory(new SaveCategoryDto(
            name: 'Original',
            slug: 'original',
            isGlobal: true
        ));

        $updated = $service->updateCategory($cat->id, new SaveCategoryDto(
            name: 'Geändert',
            slug: 'original',
            description: 'Neue Beschreibung',
            isGlobal: false,
            serviceCenterIds: [1]
        ), actorUserId: 99);

        $this->assert($updated->name === 'Geändert', 'Name aktualisiert');
        $this->assert($updated->description === 'Neue Beschreibung', 'Beschreibung aktualisiert');
        $this->assert($updated->isGlobal === false, 'isGlobal geändert');
        $this->assert($updated->serviceCenterIds === [1], 'Service-Center 1 zugewiesen');

        $this->assert(count($auditRepo->logs) === 2, '2 Audit-Logs erfasst (create, update)');
        $this->assert($auditRepo->logs[1]->action === 'category_updated', 'category_updated protokolliert');
        $this->assert($auditRepo->logs[1]->oldValues['name'] === 'Original', 'Alter Wert im Audit-Log');
        $this->assert($auditRepo->logs[1]->newValues['name'] === 'Geändert', 'Neuer Wert im Audit-Log');
    }

    private function testToggleActiveAndSoftDisable(): void
    {
        $pdo = new MockCategoryPdo();
        $repo = new InMemoryTicketCategoryRepository();
        $service = new CategoryService($pdo, $repo);

        $cat = $service->createCategory(new SaveCategoryDto(name: 'Aktiv Test', slug: 'aktiv-test', isGlobal: true));
        $this->assert($cat->isActive === true, 'Initial aktiv');

        $service->toggleActive($cat->id);
        $toggled = $service->getCategory($cat->id);
        $this->assert($toggled->isActive === false, 'Nach Toggle inaktiv');

        $activeOnly = $service->listCategories(onlyActive: true);
        $this->assert(empty($activeOnly), 'Inaktive Kategorie wird bei onlyActive ausgefiltert');

        $all = $service->listCategories(onlyActive: false);
        $this->assert(count($all) === 1, 'Inaktive Kategorie ist bei all vorhanden');
    }

    private function testDeleteCategory(): void
    {
        $pdo = new MockCategoryPdo();
        $repo = new InMemoryTicketCategoryRepository();
        $auditRepo = new MockCategoryAuditRepo();
        $audit = new AuditLoggerService($auditRepo, new \App\Core\SystemClock());
        $service = new CategoryService($pdo, $repo, $audit);

        $cat = $service->createCategory(new SaveCategoryDto(name: 'Zu Löschen', slug: 'zu-loeschen', isGlobal: true));
        $this->assert($service->getCategory($cat->id) !== null, 'Kategorie existiert');

        $deleted = $service->deleteCategory($cat->id, actorUserId: 1);
        $this->assert($deleted === true, 'Löschung erfolgreich');
        $this->assert($service->getCategory($cat->id) === null, 'Kategorie nicht mehr auffindbar');

        $lastLog = end($auditRepo->logs);
        $this->assert($lastLog->action === 'category_deleted', 'category_deleted im Audit-Log');
    }
}
