<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\LocationController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\IconHelper;
use App\Core\LocaleContext;
use App\Core\Request;
use App\Core\Session;
use App\DTOs\AssignCiUserDto;
use App\DTOs\CreateLocationDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\PaginationDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UnassignCiUserDto;
use App\DTOs\UpdateLocationDto;
use App\DTOs\UpdateUserLocationDto;
use App\Enums\CiPolicyRuleType;
use App\Enums\CiPolicySeverity;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\LocationType;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\CiPolicyRule;
use App\Models\ConfigurationItem;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CiUserAssignmentRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\LocationRepository;
use App\Repositories\ReportingRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\CiAssignmentService;
use App\Services\CiPolicyEvaluationService;
use App\Services\LocationService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use App\Services\UserService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;
use stdClass;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrationstests für F-126:
 * Hierarchische Standorte (Standort -> Gebäude -> Etage -> Raum), Benutzer-Standorte (Admin + Self-Service),
 * persönliche CI-Zuordnung mit sichtbarer Ausgabehistorie, DSGVO-/Ausmusterungs-Hooks,
 * modulunabhängige Navigation sowie eingeklappte & Top-10-begrenzte CI-Detailansicht.
 */
final class LocationAndPersonalCiAssignmentTest
{
    private string $rootDir;
    private int $assertions = 0;
    private ClockInterface $clock;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        if (getenv('APP_KEY') === false && !isset($_ENV['APP_KEY'])) {
            $testKey = 'f126-unit-test-key-32-bytes-minimum-1234';
            putenv('APP_KEY=' . $testKey);
            $_ENV['APP_KEY'] = $testKey;
        }
        $this->rootDir = dirname(__DIR__, 2);
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-30 09:00:00', new DateTimeZone('UTC'));
            }
        };
        LocaleContext::set('de');
    }

    public function runAll(): void
    {
        $this->testLocationTypeEnumAndHierarchyRules();
        $this->testLocationServiceCrudHierarchyCyclesDuplicatesAndPathSync();
        $this->testLocationDeletionProtectionAndDeactivationGuards();
        $this->testPersonalCiAssignmentReassignmentReturnAndDecommissioning();
        $this->testUserLocationSelfServiceAndGdprCleanup();
        $this->testHierarchicalSubtreeTop10TicketsAndInactiveAssignedUserPolicy();
        $this->testLocationOverviewSiteBuildingFiltersAndFullscreenPagination();
        $this->testNavigationIndependentLocationEntryForFacilityRole();
        $this->testStaticMigrationsViewsRoutesAndI18nIntegrity();

        echo "✅ [OK] LocationAndPersonalCiAssignmentTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    /**
     * Erzeugt einen konsistenten In-Memory-Datenbankspeicher + Fake-PDO für LocationRepository,
     * CiUserAssignmentRepository, CmdbRepository, UserRepository, ReportingRepository und AuditLogRepository.
     *
     * @return array{store: stdClass, pdo: PDO, auditRepo: AuditLogRepository, auditLogger: AuditLoggerService}
     */
    private function createInMemoryHarness(): array
    {
        $store = new stdClass();
        $store->nextLocationId = 1;
        $store->nextAssignmentId = 1;
        $store->locations = [];
        $store->assignments = [];
        $store->auditLogs = [];
        $store->users = [
            1 => [
                'id' => 1, 'username' => 'admin', 'email' => 'admin@example.test',
                'password_hash' => 'x', 'first_name' => 'Anna', 'last_name' => 'Admin',
                'role_id' => 1, 'role_slug' => 'admin', 'role_name' => 'Administrator', 'base_role' => 'admin',
                'is_active' => 1, 'is_anonymized' => 0, 'location_id' => null,
                'created_at' => '2026-12-30 08:00:00', 'updated_at' => '2026-12-30 08:00:00',
            ],
            2 => [
                'id' => 2, 'username' => 'revisor', 'email' => 'revisor@example.test',
                'password_hash' => 'x', 'first_name' => 'Ralf', 'last_name' => 'Revisor',
                'role_id' => 2, 'role_slug' => 'revisor', 'role_name' => 'Revisor', 'base_role' => 'revisor',
                'is_active' => 1, 'is_anonymized' => 0, 'location_id' => null,
                'created_at' => '2026-12-30 08:00:00', 'updated_at' => '2026-12-30 08:00:00',
            ],
            3 => [
                'id' => 3, 'username' => 'max', 'email' => 'max@example.test',
                'password_hash' => 'x', 'first_name' => 'Max', 'last_name' => 'Mustermann',
                'role_id' => 3, 'role_slug' => 'requester', 'role_name' => 'Melder', 'base_role' => 'requester',
                'is_active' => 1, 'is_anonymized' => 0, 'location_id' => null,
                'created_at' => '2026-12-30 08:00:00', 'updated_at' => '2026-12-30 08:00:00',
            ],
            4 => [
                'id' => 4, 'username' => 'erika', 'email' => 'erika@example.test',
                'password_hash' => 'x', 'first_name' => 'Erika', 'last_name' => 'Beispiel',
                'role_id' => 3, 'role_slug' => 'requester', 'role_name' => 'Melder', 'base_role' => 'requester',
                'is_active' => 1, 'is_anonymized' => 0, 'location_id' => null,
                'created_at' => '2026-12-30 08:00:00', 'updated_at' => '2026-12-30 08:00:00',
            ],
            5 => [
                'id' => 5, 'username' => 'inaktiv', 'email' => 'inaktiv@example.test',
                'password_hash' => 'x', 'first_name' => 'Ingo', 'last_name' => 'Inaktiv',
                'role_id' => 3, 'role_slug' => 'requester', 'role_name' => 'Melder', 'base_role' => 'requester',
                'is_active' => 0, 'is_anonymized' => 0, 'location_id' => null,
                'created_at' => '2026-12-30 08:00:00', 'updated_at' => '2026-12-30 08:00:00',
            ],
        ];
        $store->cis = [
            10 => [
                'id' => 10, 'ci_number' => 'CI-WS-260001', 'asset_tag' => 'INV-26-0001',
                'name' => 'Notebook X1', 'type' => 'workstation', 'status' => 'operational',
                'owner_id' => null, 'location_id' => null, 'location' => null,
                'assigned_user_id' => null, 'ip_address' => null, 'attributes' => null,
                'created_at' => '2026-12-30 08:00:00', 'updated_at' => '2026-12-30 08:00:00',
            ],
            11 => [
                'id' => 11, 'ci_number' => 'CI-WS-260002', 'asset_tag' => 'INV-26-0002',
                'name' => 'Notebook Alt', 'type' => 'workstation', 'status' => 'decommissioned',
                'owner_id' => null, 'location_id' => null, 'location' => null,
                'assigned_user_id' => null, 'ip_address' => null, 'attributes' => null,
                'created_at' => '2026-12-30 08:00:00', 'updated_at' => '2026-12-30 08:00:00',
            ],
            12 => [
                'id' => 12, 'ci_number' => 'CI-WS-260003', 'asset_tag' => 'INV-26-0003',
                'name' => 'Monitor 27', 'type' => 'workstation', 'status' => 'operational',
                'owner_id' => null, 'location_id' => null, 'location' => null,
                'assigned_user_id' => null, 'ip_address' => null, 'attributes' => null,
                'created_at' => '2026-12-30 08:00:00', 'updated_at' => '2026-12-30 08:00:00',
            ],
        ];
        $store->tickets = [];
        $store->ticketAssetLinks = [];

        $pdo = new class($store) extends PDO {
            private bool $inTx = false;
            public int $lastInsertIdVal = 0;

            public function __construct(private stdClass $store) {}

            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
            public function lastInsertId(?string $name = null): string|false { return (string) $this->lastInsertIdVal; }
            public function getAttribute(int $attribute): mixed
            {
                return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : null;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                $stmt = $this->prepare($query);
                if ($stmt !== false) {
                    $stmt->execute();
                }
                return $stmt;
            }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                return new class($query, $this->store, $this) extends PDOStatement {
                    /** @var list<array<string, mixed>> */
                    private array $rows = [];
                    private int $cursor = 0;
                    private int $affectedRows = 0;
                    /** @var array<string, mixed> */
                    private array $bound = [];

                    public function __construct(
                        private string $sql,
                        private stdClass $store,
                        private object $pdoRef,
                    ) {}

                    public function bindValue(int|string $param, mixed $value, int $type = PDO::PARAM_STR): bool
                    {
                        $this->bound[(string) $param] = $value;
                        return true;
                    }

                    public function execute(?array $params = null): bool
                    {
                        $p = $params !== null ? array_merge($this->bound, $params) : $this->bound;
                        $this->rows = [];
                        $this->cursor = 0;
                        $this->affectedRows = 0;
                        $sql = preg_replace('/\s+/', ' ', trim($this->sql)) ?? '';

                        // --- LOCATIONS ---
                        if (str_starts_with($sql, 'INSERT INTO `locations`')) {
                            $id = $this->store->nextLocationId++;
                            $this->store->locations[$id] = [
                                'id' => $id,
                                'parent_id' => $p[':parent_id'] !== null ? (int) $p[':parent_id'] : null,
                                'type' => (string) $p[':type'],
                                'name' => (string) $p[':name'],
                                'code' => $p[':code'] !== null ? (string) $p[':code'] : null,
                                'description' => $p[':description'] !== null ? (string) $p[':description'] : null,
                                'sort_order' => (int) ($p[':sort_order'] ?? 100),
                                'is_active' => (int) ($p[':is_active'] ?? 1),
                                'created_at' => (string) ($p[':created_at'] ?? '2026-12-30 09:00:00'),
                                'updated_at' => (string) ($p[':updated_at'] ?? '2026-12-30 09:00:00'),
                            ];
                            $this->pdoRef->lastInsertIdVal = $id;
                            return true;
                        }

                        if (str_starts_with($sql, 'UPDATE `locations` SET `is_active`')) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->locations[$id])) {
                                $this->store->locations[$id]['is_active'] = (int) $p[':is_active'];
                                $this->store->locations[$id]['updated_at'] = (string) $p[':updated_at'];
                            }
                            return true;
                        }

                        if (str_starts_with($sql, 'UPDATE `locations` SET')) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->locations[$id])) {
                                $this->store->locations[$id]['parent_id'] = $p[':parent_id'] !== null ? (int) $p[':parent_id'] : null;
                                $this->store->locations[$id]['type'] = (string) $p[':type'];
                                $this->store->locations[$id]['name'] = (string) $p[':name'];
                                $this->store->locations[$id]['code'] = $p[':code'] !== null ? (string) $p[':code'] : null;
                                $this->store->locations[$id]['description'] = $p[':description'] !== null ? (string) $p[':description'] : null;
                                $this->store->locations[$id]['sort_order'] = (int) $p[':sort_order'];
                                $this->store->locations[$id]['is_active'] = (int) $p[':is_active'];
                                $this->store->locations[$id]['updated_at'] = (string) $p[':updated_at'];
                            }
                            return true;
                        }

                        if (str_starts_with($sql, 'DELETE FROM `locations`')) {
                            unset($this->store->locations[(int) $p[':id']]);
                            return true;
                        }

                        if (str_contains($sql, 'FROM `locations` WHERE `parent_id` IS NULL')) {
                            foreach ($this->store->locations as $loc) {
                                if ($loc['parent_id'] === null) {
                                    $this->rows[] = ['id' => $loc['id'], 'name' => $loc['name']];
                                }
                            }
                            return true;
                        }

                        if (str_contains($sql, 'FROM `locations` WHERE `parent_id` = :parent_id')) {
                            $pid = (int) $p[':parent_id'];
                            foreach ($this->store->locations as $loc) {
                                if ($loc['parent_id'] === $pid) {
                                    $this->rows[] = ['id' => $loc['id'], 'name' => $loc['name']];
                                }
                            }
                            return true;
                        }

                        if (str_contains($sql, 'SELECT COUNT(*) FROM `locations` WHERE `parent_id` = :id')) {
                            $pid = (int) $p[':id'];
                            $cnt = 0;
                            foreach ($this->store->locations as $loc) {
                                if ($loc['parent_id'] === $pid) {
                                    $cnt++;
                                }
                            }
                            $this->rows = [[$cnt]];
                            return true;
                        }

                        if (str_contains($sql, 'FROM `locations`')) {
                            $locs = array_values($this->store->locations);
                            usort($locs, static function (array $a, array $b): int {
                                return ($a['sort_order'] <=> $b['sort_order'])
                                    ?: strcmp($a['name'], $b['name'])
                                    ?: ($a['id'] <=> $b['id']);
                            });
                            $this->rows = $locs;
                            return true;
                        }

                        // --- LOCATION USAGE COUNTS & SYNC ---
                        if (str_contains($sql, 'FROM `configuration_items` WHERE `location_id` IS NOT NULL GROUP BY `location_id`')) {
                            $counts = [];
                            foreach ($this->store->cis as $ci) {
                                if ($ci['location_id'] !== null) {
                                    $lid = (int) $ci['location_id'];
                                    $counts[$lid] = ($counts[$lid] ?? 0) + 1;
                                }
                            }
                            foreach ($counts as $lid => $cnt) {
                                $this->rows[] = ['location_id' => $lid, 'cnt' => $cnt];
                            }
                            return true;
                        }

                        if (str_contains($sql, 'FROM `users` WHERE `location_id` IS NOT NULL GROUP BY `location_id`')) {
                            $counts = [];
                            foreach ($this->store->users as $u) {
                                if ($u['location_id'] !== null) {
                                    $lid = (int) $u['location_id'];
                                    $counts[$lid] = ($counts[$lid] ?? 0) + 1;
                                }
                            }
                            foreach ($counts as $lid => $cnt) {
                                $this->rows[] = ['location_id' => $lid, 'cnt' => $cnt];
                            }
                            return true;
                        }

                        if (str_contains($sql, 'SELECT COUNT(*) FROM `configuration_items` WHERE `location_id` = :id')) {
                            $lid = (int) $p[':id'];
                            $cnt = 0;
                            foreach ($this->store->cis as $ci) {
                                if ((int) ($ci['location_id'] ?? 0) === $lid) {
                                    $cnt++;
                                }
                            }
                            $this->rows = [[$cnt]];
                            return true;
                        }

                        if (str_contains($sql, 'SELECT COUNT(*) FROM `users` WHERE `location_id` = :id')) {
                            $lid = (int) $p[':id'];
                            $cnt = 0;
                            foreach ($this->store->users as $u) {
                                if ((int) ($u['location_id'] ?? 0) === $lid) {
                                    $cnt++;
                                }
                            }
                            $this->rows = [[$cnt]];
                            return true;
                        }

                        if (str_contains($sql, 'UPDATE `configuration_items` SET `location` = :loc_text')) {
                            $lid = (int) $p[':loc_id'];
                            foreach ($this->store->cis as &$ci) {
                                if ((int) ($ci['location_id'] ?? 0) === $lid) {
                                    $ci['location'] = (string) $p[':loc_text'];
                                    $ci['updated_at'] = (string) ($p[':updated_at'] ?? $ci['updated_at']);
                                }
                            }
                            unset($ci);
                            return true;
                        }

                        // --- CONFIGURATION ITEMS ---
                        if (str_contains($sql, 'UPDATE `configuration_items` SET `assigned_user_id` = :assigned_user_id')) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->cis[$id])) {
                                $this->store->cis[$id]['assigned_user_id'] = $p[':assigned_user_id'] !== null ? (int) $p[':assigned_user_id'] : null;
                                $this->store->cis[$id]['updated_at'] = (string) ($p[':updated_at'] ?? '2026-12-30 09:00:00');
                            }
                            return true;
                        }

                        if (str_contains($sql, 'UPDATE `configuration_items` SET `assigned_user_id` = NULL')) {
                            $uid = (int) $p[':user_id'];
                            foreach ($this->store->cis as &$ci) {
                                if ((int) ($ci['assigned_user_id'] ?? 0) === $uid) {
                                    $ci['assigned_user_id'] = null;
                                    $ci['updated_at'] = (string) ($p[':updated_at'] ?? '2026-12-30 09:00:00');
                                }
                            }
                            unset($ci);
                            return true;
                        }

                        if (str_contains($sql, 'FROM `configuration_items` ci') && (str_contains($sql, 'WHERE ci.id = :id') || str_contains($sql, 'WHERE ci.`id` = :id'))) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->cis[$id])) {
                                $this->rows = [$this->store->cis[$id]];
                            }
                            return true;
                        }

                        if (str_contains($sql, 'FROM `configuration_items` ci') && (str_contains($sql, 'ci.assigned_user_id = :user_id') || str_contains($sql, 'ci.`assigned_user_id` = :user_id'))) {
                            $uid = (int) $p[':user_id'];
                            $excludeDecomm = str_contains($sql, "!= 'decommissioned'") || str_contains($sql, "<> 'decommissioned'");
                            foreach ($this->store->cis as $ci) {
                                if ((int) ($ci['assigned_user_id'] ?? 0) === $uid) {
                                    if ($excludeDecomm && $ci['status'] === 'decommissioned') {
                                        continue;
                                    }
                                    $this->rows[] = $ci;
                                }
                            }
                            return true;
                        }

                        // --- CI USER ASSIGNMENTS ---
                        if (str_starts_with($sql, 'INSERT INTO `ci_user_assignments`')) {
                            $id = $this->store->nextAssignmentId++;
                            $this->store->assignments[$id] = [
                                'id' => $id,
                                'ci_id' => (int) $p[':ci_id'],
                                'user_id' => $p[':user_id'] !== null ? (int) $p[':user_id'] : null,
                                'user_display_name_snapshot' => (string) $p[':snapshot'],
                                'assigned_at' => (string) $p[':assigned_at'],
                                'unassigned_at' => null,
                                'assigned_by_user_id' => $p[':assigned_by'] !== null ? (int) $p[':assigned_by'] : null,
                                'unassigned_by_user_id' => null,
                                'assign_note' => $p[':assign_note'] !== null ? (string) $p[':assign_note'] : null,
                                'return_note' => null,
                                'created_at' => (string) ($p[':created_at'] ?? $p[':assigned_at']),
                                'updated_at' => (string) ($p[':updated_at'] ?? $p[':assigned_at']),
                            ];
                            $this->pdoRef->lastInsertIdVal = $id;
                            $this->affectedRows = 1;
                            return true;
                        }

                        if (str_contains($sql, 'UPDATE `ci_user_assignments`') && str_contains($sql, 'SET `user_display_name_snapshot` = :pseudonym')) {
                            $uid = (int) $p[':user_id'];
                            foreach ($this->store->assignments as &$a) {
                                if ((int) ($a['user_id'] ?? 0) === $uid) {
                                    $a['user_display_name_snapshot'] = (string) $p[':pseudonym'];
                                    $this->affectedRows++;
                                }
                            }
                            unset($a);
                            return true;
                        }

                        if (str_contains($sql, 'UPDATE `ci_user_assignments`') && str_contains($sql, 'WHERE `user_id` = :user_id AND `unassigned_at` IS NULL')) {
                            $uid = (int) $p[':user_id'];
                            foreach ($this->store->assignments as &$a) {
                                if ((int) ($a['user_id'] ?? 0) === $uid && $a['unassigned_at'] === null) {
                                    $a['unassigned_at'] = (string) $p[':unassigned_at'];
                                    $a['unassigned_by_user_id'] = $p[':unassigned_by'] !== null ? (int) $p[':unassigned_by'] : null;
                                    $a['return_note'] = $p[':return_note'] !== null ? (string) $p[':return_note'] : null;
                                    $this->affectedRows++;
                                }
                            }
                            unset($a);
                            return true;
                        }

                        if (str_contains($sql, 'UPDATE `ci_user_assignments`') && str_contains($sql, 'WHERE `ci_id` = :ci_id AND `unassigned_at` IS NULL')) {
                            $ciId = (int) $p[':ci_id'];
                            foreach ($this->store->assignments as &$a) {
                                if ((int) $a['ci_id'] === $ciId && $a['unassigned_at'] === null) {
                                    $a['unassigned_at'] = (string) $p[':unassigned_at'];
                                    $a['unassigned_by_user_id'] = $p[':unassigned_by'] !== null ? (int) $p[':unassigned_by'] : null;
                                    $a['return_note'] = $p[':return_note'] !== null ? (string) $p[':return_note'] : null;
                                    $this->affectedRows++;
                                }
                            }
                            unset($a);
                            return true;
                        }

                        if (str_contains($sql, 'SELECT COUNT(*) FROM `ci_user_assignments` WHERE `ci_id` = :ci_id')) {
                            $ciId = (int) $p[':ci_id'];
                            $cnt = 0;
                            foreach ($this->store->assignments as $a) {
                                if ((int) $a['ci_id'] === $ciId) {
                                    $cnt++;
                                }
                            }
                            $this->rows = [[$cnt]];
                            return true;
                        }

                        if (str_contains($sql, 'FROM `ci_user_assignments`') && str_contains($sql, 'WHERE `user_id` = :user_id AND `unassigned_at` IS NULL')) {
                            $uid = (int) $p[':user_id'];
                            foreach ($this->store->assignments as $a) {
                                if ((int) ($a['user_id'] ?? 0) === $uid && $a['unassigned_at'] === null) {
                                    $this->rows[] = ['ci_id' => $a['ci_id'], 'assigned_at' => $a['assigned_at']];
                                }
                            }
                            return true;
                        }

                        if (str_contains($sql, 'FROM `ci_user_assignments` a')) {
                            $ciId = (int) $p[':ci_id'];
                            $onlyActive = str_contains($sql, 'a.`unassigned_at` IS NULL');
                            $matched = [];
                            foreach ($this->store->assignments as $a) {
                                if ((int) $a['ci_id'] !== $ciId) {
                                    continue;
                                }
                                if ($onlyActive && $a['unassigned_at'] !== null) {
                                    continue;
                                }
                                $row = $a;
                                $u = $this->store->users[$a['user_id'] ?? 0] ?? null;
                                $row['user_first_name'] = $u['first_name'] ?? null;
                                $row['user_last_name'] = $u['last_name'] ?? null;
                                $row['user_email'] = $u['email'] ?? null;
                                $row['user_department'] = $u['department'] ?? null;
                                $row['user_is_active'] = $u['is_active'] ?? null;
                                $row['user_is_anonymized'] = $u['is_anonymized'] ?? 0;
                                $ab = $this->store->users[$a['assigned_by_user_id'] ?? 0] ?? null;
                                $row['assigned_by_first_name'] = $ab['first_name'] ?? null;
                                $row['assigned_by_last_name'] = $ab['last_name'] ?? null;
                                $ub = $this->store->users[$a['unassigned_by_user_id'] ?? 0] ?? null;
                                $row['unassigned_by_first_name'] = $ub['first_name'] ?? null;
                                $row['unassigned_by_last_name'] = $ub['last_name'] ?? null;
                                $matched[] = $row;
                            }
                            usort($matched, static fn(array $x, array $y): int => ($y['assigned_at'] <=> $x['assigned_at']) ?: ($y['id'] <=> $x['id']));
                            if (preg_match('/LIMIT\s+(\d+)\s+OFFSET\s+(\d+)/', $sql, $m)) {
                                $matched = array_slice($matched, (int) $m[2], (int) $m[1]);
                            } elseif ($onlyActive) {
                                $matched = array_slice($matched, 0, 1);
                            }
                            $this->rows = $matched;
                            return true;
                        }

                        // --- USERS ---
                        if (str_contains($sql, 'UPDATE `users` SET `location_id` = :location_id')) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->users[$id])) {
                                $this->store->users[$id]['location_id'] = $p[':location_id'] !== null ? (int) $p[':location_id'] : null;
                                $this->store->users[$id]['updated_at'] = (string) ($p[':updated_at'] ?? '2026-12-30 09:00:00');
                            }
                            return true;
                        }

                        if (str_contains($sql, 'UPDATE `users`') && str_contains($sql, '`location_id` = NULL')) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->users[$id])) {
                                $this->store->users[$id]['location_id'] = null;
                            }
                            return true;
                        }

                        if (str_contains($sql, 'UPDATE `users`') && str_contains($sql, '`is_anonymized` = 1')) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->users[$id])) {
                                $this->store->users[$id]['username'] = (string) ($p[':username'] ?? "anon_{$id}");
                                $this->store->users[$id]['email'] = (string) ($p[':email'] ?? "anon_{$id}@deleted.invalid");
                                $this->store->users[$id]['first_name'] = 'Gelöschter';
                                $this->store->users[$id]['last_name'] = 'Benutzer';
                                $this->store->users[$id]['is_active'] = 0;
                                $this->store->users[$id]['is_anonymized'] = 1;
                            }
                            return true;
                        }

                        if (str_contains($sql, 'SELECT `email` FROM `users` WHERE `id` = :id')) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->users[$id])) {
                                $this->rows = [['email' => $this->store->users[$id]['email']]];
                            }
                            return true;
                        }

                        if (str_contains($sql, 'FROM `users`') && (str_contains($sql, 'WHERE u.`id` = :id') || str_contains($sql, 'WHERE u.id = :id'))) {
                            $id = (int) $p[':id'];
                            if (isset($this->store->users[$id])) {
                                $this->rows = [$this->store->users[$id]];
                            }
                            return true;
                        }

                        if (str_contains($sql, 'SELECT `id`, `first_name`, `last_name`, `email` FROM `users` WHERE `id` IN')) {
                            foreach ($p as $val) {
                                $uid = (int) $val;
                                if (isset($this->store->users[$uid])) {
                                    $u = $this->store->users[$uid];
                                    $this->rows[] = [
                                        'id' => $u['id'],
                                        'first_name' => $u['first_name'],
                                        'last_name' => $u['last_name'],
                                        'email' => $u['email'],
                                    ];
                                }
                            }
                            return true;
                        }

                        // --- TICKET ASSET LINKS (TOP 10 & COUNT) ---
                        if (str_contains($sql, 'SELECT COUNT(*)') && str_contains($sql, 'FROM `ticket_asset_links`')) {
                            $ciId = (int) $p[':ci_id'];
                            $cnt = 0;
                            foreach ($this->store->ticketAssetLinks as $link) {
                                if ($link['ci_id'] === $ciId && isset($this->store->tickets[$link['ticket_id']])) {
                                    $cnt++;
                                }
                            }
                            $this->rows = [[$cnt]];
                            return true;
                        }

                        if (str_contains($sql, 'FROM `ticket_asset_links`') && str_contains($sql, 'JOIN `tickets` t')) {
                            $ciId = (int) $p[':ci_id'];
                            $matched = [];
                            foreach ($this->store->ticketAssetLinks as $link) {
                                if ($link['ci_id'] === $ciId && isset($this->store->tickets[$link['ticket_id']])) {
                                    $t = $this->store->tickets[$link['ticket_id']];
                                    $t['impact_type'] = $link['impact_type'];
                                    $matched[] = $t;
                                }
                            }
                            usort($matched, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']) ?: ($b['id'] <=> $a['id']));
                            $limit = 10;
                            if (isset($p[':limit'])) {
                                $limit = (int) $p[':limit'];
                            } elseif (preg_match('/FETCH NEXT\s+(\d+)\s+ROWS/i', $sql, $m)) {
                                $limit = (int) $m[1];
                            } elseif (preg_match('/LIMIT\s+(\d+)/i', $sql, $m)) {
                                $limit = (int) $m[1];
                            }
                            $this->rows = array_slice($matched, 0, $limit);
                            return true;
                        }

                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return $this->rows[$this->cursor++] ?? false;
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return $this->rows;
                    }

                    public function rowCount(): int
                    {
                        return $this->affectedRows;
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        $row = $this->rows[$this->cursor++] ?? null;
                        if (!is_array($row)) {
                            return false;
                        }
                        $vals = array_values($row);
                        return $vals[$column] ?? false;
                    }
                };
            }
        };

        $auditRepo = new class($pdo, $store) extends AuditLogRepository {
            public function __construct(PDO $p, private stdClass $store) { parent::__construct($p); }
            public function record(RecordAuditLogDto $dto): int
            {
                $this->store->auditLogs[] = $dto;
                return count($this->store->auditLogs);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->store->auditLogs[] = $dto;
                return count($this->store->auditLogs);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        return [
            'store'       => $store,
            'pdo'         => $pdo,
            'auditRepo'   => $auditRepo,
            'auditLogger' => $auditLogger,
        ];
    }

    private function testLocationTypeEnumAndHierarchyRules(): void
    {
        $this->assertEquals([null], LocationType::SITE->allowedParentTypes(), 'Site only allows root (null) parent');
        $this->assertEquals([LocationType::SITE], LocationType::BUILDING->allowedParentTypes(), 'Building requires Site parent');
        $this->assertEquals([LocationType::BUILDING], LocationType::FLOOR->allowedParentTypes(), 'Floor requires Building parent');
        $this->assertEquals(
            [LocationType::FLOOR, LocationType::BUILDING, LocationType::SITE],
            LocationType::ROOM->allowedParentTypes(),
            'Room can be attached to Floor, Building or Site',
        );
        $this->assertEquals(LocationType::BUILDING, LocationType::SITE->defaultChildType(), 'Default child of Site is Building');
        $this->assertEquals(LocationType::FLOOR, LocationType::BUILDING->defaultChildType(), 'Default child of Building is Floor');
        $this->assertEquals(LocationType::ROOM, LocationType::FLOOR->defaultChildType(), 'Default child of Floor is Room');
        $this->assertEquals(null, LocationType::ROOM->defaultChildType(), 'Room has no child type');
        $this->assertTrue(!LocationType::ROOM->canHaveChildren(), 'Room cannot have children');

        foreach (LocationType::cases() as $case) {
            $svg = IconHelper::render($case->iconKey());
            $this->assertTrue(str_contains($svg, '<svg'), "IconHelper renders SVG for LocationType::{$case->name}");
            $this->assertTrue(str_starts_with($case->badgeClass(), 'badge-'), "Badge class valid for LocationType::{$case->name}");
        }
    }

    private function testLocationServiceCrudHierarchyCyclesDuplicatesAndPathSync(): void
    {
        $h = $this->createInMemoryHarness();
        /** @var PDO $pdo */
        $pdo = $h['pdo'];
        /** @var stdClass $store */
        $store = $h['store'];
        $locService = new LocationService($pdo, new LocationRepository($pdo), $h['auditRepo'], $this->clock);

        $site = $locService->createLocation(new CreateLocationDto(
            parentId: null, type: LocationType::SITE, name: 'Werk Nord', code: 'WN',
            description: 'Hauptwerk', sortOrder: 10, isActive: true, actorUserId: 1,
        ));
        $building = $locService->createLocation(new CreateLocationDto(
            parentId: $site->id, type: LocationType::BUILDING, name: 'Gebäude A', code: 'GA',
            description: null, sortOrder: 10, isActive: true, actorUserId: 1,
        ));
        $floor = $locService->createLocation(new CreateLocationDto(
            parentId: $building->id, type: LocationType::FLOOR, name: '2. OG', code: 'OG2',
            description: null, sortOrder: 20, isActive: true, actorUserId: 1,
        ));
        $room = $locService->createLocation(new CreateLocationDto(
            parentId: $floor->id, type: LocationType::ROOM, name: 'Raum 204', code: 'R204',
            description: null, sortOrder: 10, isActive: true, actorUserId: 1,
        ));
        // Raum direkt unter Standort (ohne Gebäude/Etage)
        $directRoom = $locService->createLocation(new CreateLocationDto(
            parentId: $site->id, type: LocationType::ROOM, name: 'Pforte', code: 'PF',
            description: null, sortOrder: 5, isActive: true, actorUserId: 1,
        ));

        $this->assertEquals('Werk Nord › Gebäude A › 2. OG › Raum 204', $room->fullPath, 'Full 4-level path built cleanly');
        $this->assertEquals(3, $room->depth, 'Room depth is 3');
        $this->assertEquals('Werk Nord › Pforte', $directRoom->fullPath, 'Direct Room under Site supported');

        // Ungültige Hierarchien abweisen
        $this->assertThrows(ValidationException::class, fn() => $locService->createLocation(new CreateLocationDto(
            parentId: $site->id, type: LocationType::SITE, name: 'Unterstandort', actorUserId: 1,
        )), 'Site cannot have parent');
        $this->assertThrows(ValidationException::class, fn() => $locService->createLocation(new CreateLocationDto(
            parentId: null, type: LocationType::BUILDING, name: 'Ohne Standort', actorUserId: 1,
        )), 'Building requires parent');
        $this->assertThrows(ValidationException::class, fn() => $locService->createLocation(new CreateLocationDto(
            parentId: $site->id, type: LocationType::FLOOR, name: 'Etage direkt an Site', actorUserId: 1,
        )), 'Floor cannot sit directly under Site');

        // Case-insensitive Geschwister-Duplikat verbieten, gleicher Name unter anderem Parent erlaubt
        $this->assertThrows(ValidationException::class, fn() => $locService->createLocation(new CreateLocationDto(
            parentId: $floor->id, type: LocationType::ROOM, name: 'raum 204', actorUserId: 1,
        )), 'Duplicate sibling rejected case-insensitively');
        $sameNameElsewhere = $locService->createLocation(new CreateLocationDto(
            parentId: $building->id, type: LocationType::ROOM, name: 'Raum 204', actorUserId: 1,
        ));
        $this->assertTrue($sameNameElsewhere->id > 0, 'Same name allowed under different parent');

        // Zyklus-Prüfung beim Umhängen
        $this->assertThrows(ValidationException::class, fn() => $locService->updateLocation(new UpdateLocationDto(
            id: $building->id, parentId: $room->id, type: LocationType::ROOM, name: 'Gebäude A', actorUserId: 1,
        )), 'Moving ancestor under descendant rejected as cycle');

        // CI mit Raum 204 verknüpfen & Gebäude umbenennen -> Klartextpfad im gesamten Teilbaum wird synchronisiert!
        $store->cis[10]['location_id'] = $room->id;
        $store->cis[10]['location'] = $room->fullPath;
        $store->cis[12]['location_id'] = $directRoom->id;
        $store->cis[12]['location'] = $directRoom->fullPath;

        $locService->updateLocation(new UpdateLocationDto(
            id: $building->id, parentId: $site->id, type: LocationType::BUILDING, name: 'Haus A', code: 'HA',
            description: null, sortOrder: 10, isActive: true, actorUserId: 1,
        ));

        $this->assertEquals(
            'Werk Nord › Haus A › 2. OG › Raum 204',
            $store->cis[10]['location'],
            'Renaming parent building synchronizes CI plaintext location across subtree',
        );
        $this->assertEquals(
            'Werk Nord › Pforte',
            $store->cis[12]['location'],
            'Unrelated branch CI location remains unchanged',
        );
        $this->assertTrue(count($store->auditLogs) >= 6, 'Location mutations recorded in audit log');
    }

    private function testLocationDeletionProtectionAndDeactivationGuards(): void
    {
        $h = $this->createInMemoryHarness();
        $pdo = $h['pdo'];
        $store = $h['store'];
        $locService = new LocationService($pdo, new LocationRepository($pdo), $h['auditRepo'], $this->clock);

        $site = $locService->createLocation(new CreateLocationDto(null, LocationType::SITE, 'Campus', actorUserId: 1));
        $bld = $locService->createLocation(new CreateLocationDto($site->id, LocationType::BUILDING, 'Haus 1', actorUserId: 1));
        $room = $locService->createLocation(new CreateLocationDto($bld->id, LocationType::ROOM, 'Raum 101', actorUserId: 1));

        // 1. Löschschutz bei Unterknoten
        $this->assertThrows(ValidationException::class, fn() => $locService->deleteLocation($bld->id, 1), 'Cannot delete node with children');

        // 2. Löschschutz bei CI-Referenz
        $store->cis[10]['location_id'] = $room->id;
        $this->assertThrows(ValidationException::class, fn() => $locService->deleteLocation($room->id, 1), 'Cannot delete location referenced by CI');
        $store->cis[10]['location_id'] = null;

        // 3. Löschschutz bei Benutzer-Referenz
        $store->users[3]['location_id'] = $room->id;
        $this->assertThrows(ValidationException::class, fn() => $locService->deleteLocation($room->id, 1), 'Cannot delete location referenced by user');
        $store->users[3]['location_id'] = null;

        // 4. Deaktivierung des Eltern-Gebäudes sperrt auch den Unter-Raum (Active-Ancestor-Guard)
        $locService->toggleActive($bld->id, 1);
        $this->assertThrows(ValidationException::class, fn() => $locService->assertActiveLocation($room->id), 'Descendant of inactive building rejected');
        $activeTree = $locService->listTree(onlyActive: true);
        $this->assertEquals(1, count($activeTree), 'Only active root site returned in active tree');

        // 5. Reaktivieren & unreferenziertes Blatt löschen
        $locService->toggleActive($bld->id, 1);
        $checkedRoom = $locService->assertActiveLocation($room->id);
        $this->assertEquals($room->id, $checkedRoom->id, 'Reactivated branch allows room selection again');

        $locService->deleteLocation($room->id, 1);
        $this->assertEquals(null, $locService->getById($room->id), 'Unreferenced leaf location deleted');
    }

    private function testPersonalCiAssignmentReassignmentReturnAndDecommissioning(): void
    {
        $h = $this->createInMemoryHarness();
        $pdo = $h['pdo'];
        $store = $h['store'];

        $cmdbRepo = new CmdbRepository($pdo);
        $assignRepo = new CiUserAssignmentRepository($pdo);
        $userRepo = new UserRepository($pdo);
        $assignService = new CiAssignmentService($pdo, $cmdbRepo, $assignRepo, $userRepo, $h['auditRepo'], $this->clock);

        // 1. Erstausgabe an Max (ID 3)
        $first = $assignService->assignCiToUser(new AssignCiUserDto(ciId: 10, userId: 3, note: 'Erstausgabe Onboarding', actorUserId: 1));
        $this->assertEquals(3, $first->userId, 'First assignment targets Max');
        $this->assertEquals('Max Mustermann', $first->userDisplayName, 'Display name resolves full name');
        $this->assertEquals('Erstausgabe Onboarding', $first->assignNote, 'Assign note persisted');
        $this->assertTrue($first->isActive(), 'First assignment is active');
        $this->assertEquals(3, $store->cis[10]['assigned_user_id'], 'CI assigned_user_id updated');

        // 2. Erneute Zuweisung an denselben Benutzer ist idempotent (kein Duplikat in der Historie)
        $same = $assignService->assignCiToUser(new AssignCiUserDto(ciId: 10, userId: 3, actorUserId: 1));
        $this->assertEquals($first->id, $same->id, 'Re-assigning to same user is idempotent and returns existing assignment');
        $this->assertEquals(1, $assignService->countHistory(10), 'No duplicate history entry created on idempotent assign');

        // 3. Zuweisung an inaktiven Benutzer abweisen
        $this->assertThrows(ValidationException::class, fn() => $assignService->assignCiToUser(new AssignCiUserDto(ciId: 10, userId: 5, actorUserId: 1)), 'Assignment to inactive user rejected');

        // 4. Zuweisung auf ausgemustertes CI abweisen
        $this->assertThrows(ValidationException::class, fn() => $assignService->assignCiToUser(new AssignCiUserDto(ciId: 11, userId: 3, actorUserId: 1)), 'Decommissioned CI cannot be assigned');

        // 5. Umzuweisung an Erika (ID 4) schließt Vorgänger atomar & bewahrt Chronologie
        $second = $assignService->assignCiToUser(new AssignCiUserDto(ciId: 10, userId: 4, note: 'Weitergabe Abteilung', actorUserId: 1));
        $this->assertEquals(4, $second->userId, 'Second assignment targets Erika');
        $this->assertEquals(4, $store->cis[10]['assigned_user_id'], 'CI now points to Erika');
        $this->assertEquals(2, $assignService->countHistory(10), 'History contains both assignments');
        $history = $assignService->getHistory(10, 10, 0);
        $this->assertEquals(4, $history[0]->userId, 'Newest entry is Erika (active)');
        $this->assertTrue($history[0]->isActive(), 'Erika entry is active');
        $this->assertEquals(3, $history[1]->userId, 'Previous entry is Max (closed)');
        $this->assertTrue(!$history[1]->isActive(), 'Max entry is closed');
        $this->assertTrue($history[1]->returnNote !== null && $history[1]->returnNote !== '', 'Return note populated automatically on reassignment');

        // 6. Rücknahme (Unassign)
        $assignService->unassignCiUser(new UnassignCiUserDto(ciId: 10, note: 'Rückgabe IT-Lager', actorUserId: 1));
        $this->assertEquals(null, $store->cis[10]['assigned_user_id'], 'CI assigned_user_id cleared on return');
        $this->assertEquals(null, $assignService->getActiveAssignment(10), 'No active assignment after return');
        $this->assertEquals(2, $assignService->countHistory(10), 'History preserved after return');

        // 7. Ausmusterungs-Hook (closeActiveAssignmentForDecommissioning)
        $assignService->assignCiToUser(new AssignCiUserDto(ciId: 10, userId: 3, note: 'Ersatzgerät', actorUserId: 1));
        $assignService->closeActiveAssignmentForDecommissioning(ciId: 10, actorUserId: 1);
        $this->assertEquals(null, $store->cis[10]['assigned_user_id'], 'Decommissioning clears assigned_user_id');
        $this->assertEquals(null, $assignService->getActiveAssignment(10), 'Decommissioning closes active assignment');

        // 8. IRM-Austritts-Hook (unassignAllForUser) + Profil-Übersicht (getActiveAssignedCisForUser)
        $assignService->assignCiToUser(new AssignCiUserDto(ciId: 10, userId: 3, actorUserId: 1));
        $assignService->assignCiToUser(new AssignCiUserDto(ciId: 12, userId: 3, actorUserId: 1));
        $userDevices = $assignService->getActiveAssignedCisForUser(3);
        $this->assertEquals(2, count($userDevices), 'getActiveAssignedCisForUser lists 2 active devices');
        $this->assertTrue($userDevices[0]['assigned_at'] instanceof DateTimeImmutable, 'Assigned timestamp provided for profile table');

        $closedCount = $assignService->unassignAllForUser(userId: 3, returnNote: 'Mitarbeiteraustritt', actorUserId: 1);
        $this->assertEquals(2, $closedCount, 'Leaver bulk unassign closes both open devices');
        $this->assertEquals(0, count($assignService->getActiveAssignedCisForUser(3)), 'Zero devices remain after leaver unassign');
    }

    private function testUserLocationSelfServiceAndGdprCleanup(): void
    {
        $h = $this->createInMemoryHarness();
        $pdo = $h['pdo'];
        $store = $h['store'];

        $locService = new LocationService($pdo, new LocationRepository($pdo), $h['auditRepo'], $this->clock);
        $site = $locService->createLocation(new CreateLocationDto(null, LocationType::SITE, 'Hauptsitz', actorUserId: 1));
        $room = $locService->createLocation(new CreateLocationDto($site->id, LocationType::ROOM, 'Büro 12', actorUserId: 1));
        $inactiveRoom = $locService->createLocation(new CreateLocationDto($site->id, LocationType::ROOM, 'Altbau', isActive: false, actorUserId: 1));

        $userRepo = new UserRepository($pdo);
        $userService = new UserService($pdo, $userRepo, new RoleRepository($pdo), $h['auditLogger'], $this->clock);

        // 1. Freiwillige Selbstpflege durch Melder (ID 3)
        $updated = $userService->updateSelfLocation(new UpdateUserLocationDto(
            userId: 3, locationId: $room->id, actorUserId: 3, ipAddress: '127.0.0.1',
        ));
        $this->assertEquals($room->id, $updated->locationId, 'User self-service sets active workplace location');
        $this->assertEquals('Hauptsitz › Büro 12', $updated->locationPath, 'Resolved locationPath hydrated on User');

        // 2. Deaktivierter Standort wird fail-closed abgelehnt
        $this->assertThrows(ValidationException::class, fn() => $userService->updateSelfLocation(new UpdateUserLocationDto(
            userId: 3, locationId: $inactiveRoom->id, actorUserId: 3,
        )), 'Self-service rejects inactive location');

        // 3. Revisor (Read-Only) wird fail-closed abgewiesen (403)
        $this->assertThrows(AuthorizationException::class, fn() => $userService->updateSelfLocation(new UpdateUserLocationDto(
            userId: 2, locationId: $room->id, actorUserId: 2,
        )), 'Revisor cannot update self location (fail-closed 403)');

        // 4. Persönliches Gerät zuweisen und anschließend Art.-17-DSGVO-Anonymisierung prüfen
        $assignService = new CiAssignmentService($pdo, new CmdbRepository($pdo), new CiUserAssignmentRepository($pdo), $userRepo, $h['auditRepo'], $this->clock);
        $assignService->assignCiToUser(new AssignCiUserDto(ciId: 10, userId: 3, note: 'DSGVO-Test', actorUserId: 1));

        (new ReportingRepository($pdo))->anonymizeUser(3);

        $this->assertEquals(null, $store->users[3]['location_id'], 'GDPR anonymization clears users.location_id');
        $this->assertEquals(null, $store->cis[10]['assigned_user_id'], 'GDPR anonymization clears CI assigned_user_id');
        $hist = $assignService->getHistory(10, 10, 0);
        $this->assertEquals(1, count($hist), 'History row retained for inventory audit');
        $this->assertTrue(!$hist[0]->isActive(), 'Open assignment closed during GDPR anonymization');
        $this->assertEquals('Ehemaliger Mitarbeiter (DSGVO #3)', $hist[0]->userDisplayName, 'Name snapshot pseudonymized per Art. 17 GDPR');
        $this->assertEquals(null, $hist[0]->userEmail, 'Anonymized user email not leaked in handover history');
    }

    private function testHierarchicalSubtreeTop10TicketsAndInactiveAssignedUserPolicy(): void
    {
        $h = $this->createInMemoryHarness();
        $pdo = $h['pdo'];
        $store = $h['store'];

        // 1. Teilbaum-Ermittlung für hierarchische CMDB-Filterung
        $locRepo = new LocationRepository($pdo);
        $locService = new LocationService($pdo, $locRepo, $h['auditRepo'], $this->clock);
        $site = $locService->createLocation(new CreateLocationDto(null, LocationType::SITE, 'Campus', actorUserId: 1));
        $bldA = $locService->createLocation(new CreateLocationDto($site->id, LocationType::BUILDING, 'Gebäude A', actorUserId: 1));
        $flA1 = $locService->createLocation(new CreateLocationDto($bldA->id, LocationType::FLOOR, '1. OG', actorUserId: 1));
        $rmA1 = $locService->createLocation(new CreateLocationDto($flA1->id, LocationType::ROOM, 'Raum 101', actorUserId: 1));
        $bldB = $locService->createLocation(new CreateLocationDto($site->id, LocationType::BUILDING, 'Gebäude B', actorUserId: 1));

        $subtreeA = $locService->getSubtreeIds($bldA->id);
        $this->assertEquals([$bldA->id, $flA1->id, $rmA1->id], $subtreeA, 'Subtree for Building A includes Floor and Room only');
        $this->assertTrue(!in_array($bldB->id, $subtreeA, true), 'Building B excluded from Building A subtree');

        // 2. ConfigurationItem::displayLocation() bevorzugt hierarchischen Pfad
        $ciWithPath = new ConfigurationItem(
            id: 10, ciNumber: 'CI-WS-1', name: 'NB', type: CiType::WORKSTATION, status: CiStatus::OPERATIONAL,
            ownerId: null, ownerName: null, location: 'Alter Freitext', ipAddress: null, attributes: null,
            createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
            locationId: $rmA1->id, locationPath: 'Campus › Gebäude A › 1. OG › Raum 101',
            assignedUserId: 5, assignedUserName: 'Ingo Inaktiv',
        );
        $this->assertEquals('Campus › Gebäude A › 1. OG › Raum 101', $ciWithPath->displayLocation(), 'displayLocation prefers hierarchical locationPath');

        // 3. Top-10-Begrenzung & Gesamtzählung für verknüpfte Tickets
        for ($i = 1; $i <= 13; $i++) {
            $store->tickets[$i] = [
                'id' => $i,
                'ticket_number' => sprintf('INC#2026-12-30-%04d', $i),
                'title' => "Störung {$i}",
                'type' => 'incident',
                'status' => 'new',
                'priority' => 'p3_medium',
                'created_at' => sprintf('2026-12-30 08:%02d:00', $i),
            ];
            $store->ticketAssetLinks[] = ['ticket_id' => $i, 'ci_id' => 10, 'impact_type' => 'affected'];
        }
        $cmdbRepo = new CmdbRepository($pdo);
        $top10 = $cmdbRepo->findRecentTicketsForCi(10, 10);
        $total = $cmdbRepo->countRecentTicketsForCi(10);
        $this->assertEquals(10, count($top10), 'Top-10 query returns exactly 10 linked tickets');
        $this->assertEquals(13, $total, 'countRecentTicketsForCi returns full total of 13');
        $this->assertEquals('INC#2026-12-30-0013', $top10[0]['ticket_number'], 'Newest linked ticket is first');

        // 4. CMDB Health Policy: inaktiver persönlich zugewiesener Benutzer wird durch inactive_owner erkannt
        $fakePolicyRepo = new class($pdo) extends CiPolicyRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findUserStatusById(int $userId): array
            {
                return $userId === 5
                    ? ['exists' => true, 'is_active' => false, 'full_name' => 'Ingo Inaktiv']
                    : ['exists' => true, 'is_active' => true, 'full_name' => 'Aktiv'];
            }
        };
        $policyService = new CiPolicyEvaluationService($fakePolicyRepo, $cmdbRepo, $h['auditRepo'], $pdo, $this->clock);
        $ref = new \ReflectionMethod(CiPolicyEvaluationService::class, 'checkInactiveOwner');
        $ref->setAccessible(true);
        $violationMsg = $ref->invoke($policyService, $ciWithPath, $this->clock->now());
        $this->assertTrue(is_string($violationMsg) && str_contains($violationMsg, 'Ingo Inaktiv'), 'inactive_owner policy detects deactivated personally assigned user');
    }

    private function testLocationOverviewSiteBuildingFiltersAndFullscreenPagination(): void
    {
        $h = $this->createInMemoryHarness();
        $pdo = $h['pdo'];
        $locService = new LocationService($pdo, new LocationRepository($pdo), $h['auditRepo'], $this->clock);

        $site1 = $locService->createLocation(new CreateLocationDto(null, LocationType::SITE, 'Werk Nord', 'WN', actorUserId: 1));
        $bld1a = $locService->createLocation(new CreateLocationDto($site1->id, LocationType::BUILDING, 'Gebäude A', 'GA', actorUserId: 1));
        $fl1a  = $locService->createLocation(new CreateLocationDto($bld1a->id, LocationType::FLOOR, '1. OG', null, actorUserId: 1));
        $rm1a  = $locService->createLocation(new CreateLocationDto($fl1a->id, LocationType::ROOM, 'Raum 101', null, actorUserId: 1));
        $bld1b = $locService->createLocation(new CreateLocationDto($site1->id, LocationType::BUILDING, 'Gebäude B', 'GB', actorUserId: 1));

        $site2 = $locService->createLocation(new CreateLocationDto(null, LocationType::SITE, 'Werk Süd', 'WS', actorUserId: 1));
        $bld2a = $locService->createLocation(new CreateLocationDto($site2->id, LocationType::BUILDING, 'Halle 1', 'H1', actorUserId: 1));

        // 1. Subtree-Filter für Standort 1 enthält Gebäude A, 1. OG, Raum 101, Gebäude B, aber nicht Werk Süd
        $site1Subtree = $locService->getSubtreeIds($site1->id);
        $this->assertEquals(5, count($site1Subtree), 'Site 1 subtree has 5 entries');
        $this->assertTrue(!in_array($site2->id, $site1Subtree, true) && !in_array($bld2a->id, $site1Subtree, true), 'Site 2 excluded from Site 1 subtree');

        // 2. Subtree-Filter für Gebäude A enthält Gebäude A, 1. OG und Raum 101 (3 Einträge)
        $bld1aSubtree = $locService->getSubtreeIds($bld1a->id);
        $this->assertEquals([$bld1a->id, $fl1a->id, $rm1a->id], $bld1aSubtree, 'Building A subtree includes Building A, Floor, Room');

        // 3. PaginationDto für /locations aktiviert Auto-Viewport (F-102) & Tabellen-Vollbild (F-121) und erhält site_id/building_id
        $prevGet = $_GET;
        $prevReqMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        try {
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_GET = [
                'site_id'     => (string) $site1->id,
                'building_id' => (string) $bld1a->id,
                'per_page'    => '25',
            ];
            $req = new Request();
            $all = $locService->listTree(onlyActive: false, includeUsageCounts: true);
            $paged = PaginationDto::paginateArray(
                request:           $req,
                allItems:          $all,
                basePath:          '/locations',
                queryParams:       [
                    'site_id'     => (string) $site1->id,
                    'building_id' => (string) $bld1a->id,
                ],
                autoModeEnabled:   true,
                viewportKey:       'locations',
                fullscreenEnabled: true,
            );
            /** @var PaginationDto $dto */
            $dto = $paged['pagination'];
            $this->assertEquals('locations', $dto->fullscreenKey(), 'Locations table fullscreen key is "locations"');
            $this->assertTrue($dto->autoModeEnabled && $dto->fullscreenEnabled, 'Locations table enables F-102 viewport and F-121 fullscreen');
            $this->assertTrue(str_contains($dto->urlForPage(1), 'site_id=' . $site1->id), 'Pagination preserves site_id filter');
            $this->assertTrue(str_contains($dto->urlForPage(1), 'building_id=' . $bld1a->id), 'Pagination preserves building_id filter');
        } finally {
            $_GET = $prevGet;
            if ($prevReqMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $prevReqMethod;
            }
        }
    }

    private function testNavigationIndependentLocationEntryForFacilityRole(): void
    {
        $disabledCmdbModuleService = new class extends ModuleManagementService {
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool
            {
                $key = $module instanceof SystemModule ? $module->value : $module;
                return $key !== SystemModule::CMDB->value;
            }
        };

        $noDbMim = static fn(int $id): bool => false;
        $noDbZero = static fn(): int => 0;
        $noDbDue = static fn(int $u, string $r): int => 0;

        $navFacility = new NavigationService(
            moduleService:                 $disabledCmdbModuleService,
            permissionChecker:             static fn(string $perm): bool => in_array($perm, ['location.view', 'location.manage'], true),
            mimResponderChecker:           $noDbMim,
            pendingDualControlCounter:     $noDbZero,
            openContractViolationsCounter: $noDbZero,
            dueFollowUpsCounter:           $noDbDue,
        );
        $groupsFacility = $navFacility->buildForContext(new NavigationContextDto(
            currentPath: '/locations', currentTab: '', roleSlug: 'facility_manager', userId: 99, isReadOnlyRevisor: false,
        ));
        $groupIdsFacility = array_map(static fn($g): string => $g->id, $groupsFacility);
        $this->assertTrue(in_array('locations', $groupIdsFacility, true), 'Facility role sees independent Locations & Rooms nav entry even when CMDB is disabled');
        $this->assertTrue(!in_array('cmdb', $groupIdsFacility, true), 'CMDB nav group stays hidden when CMDB module is disabled');

        $navRequester = new NavigationService(
            moduleService:                 $disabledCmdbModuleService,
            permissionChecker:             static fn(string $perm): bool => $perm === 'ticket.create',
            mimResponderChecker:           $noDbMim,
            pendingDualControlCounter:     $noDbZero,
            openContractViolationsCounter: $noDbZero,
            dueFollowUpsCounter:           $noDbDue,
        );
        $groupsRequester = $navRequester->buildForContext(new NavigationContextDto(
            currentPath: '/', currentTab: '', roleSlug: 'requester', userId: 3, isReadOnlyRevisor: false,
        ));
        $groupIdsRequester = array_map(static fn($g): string => $g->id, $groupsRequester);
        $this->assertTrue(!in_array('locations', $groupIdsRequester, true), 'Requester without location permissions does not see Locations nav entry');
    }

    private function testStaticMigrationsViewsRoutesAndI18nIntegrity(): void
    {
        $migFiles = [
            'database/migrations/106_add_locations_and_personal_ci_assignments.sql',
            'database/migrations/mysql/106_add_locations_and_personal_ci_assignments.sql',
            'database/migrations/pgsql/106_add_locations_and_personal_ci_assignments.sql',
            'database/migrations/sqlsrv/106_add_locations_and_personal_ci_assignments.sql',
        ];
        foreach ($migFiles as $rel) {
            $this->assertTrue(is_file($this->rootDir . '/' . $rel), "Migration file exists: {$rel}");
        }
        $this->assertEquals(
            file_get_contents($this->rootDir . '/' . $migFiles[0]),
            file_get_contents($this->rootDir . '/' . $migFiles[1]),
            'MySQL root and mysql/ Migration 106 are byte-identical',
        );
        $pgsqlSql = (string) file_get_contents($this->rootDir . '/' . $migFiles[2]);
        $this->assertTrue(str_contains($pgsqlSql, 'SMALLINT NOT NULL DEFAULT 1'), 'PostgreSQL migration uses SMALLINT flags');
        $sqlsrvSql = (string) file_get_contents($this->rootDir . '/' . $migFiles[3]);
        $this->assertTrue(!str_contains($sqlsrvSql, 'ON DELETE SET NULL'), 'MSSQL migration avoids ON DELETE SET NULL cascade paths (Msg 1785)');

        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        foreach (['/locations', '/api/locations/active', '/profile/location', '/cmdb/{id}/assign-user', '/cmdb/{id}/unassign-user'] as $r) {
            $this->assertTrue(str_contains($routes, $r), "Route registered: {$r}");
        }

        $showView = (string) file_get_contents($this->rootDir . '/views/cmdb/show.php');
        $this->assertTrue(str_contains($showView, 'data-cmdb-detail-cards="true"'), 'CI detail view has collapsible card wrapper');
        $this->assertTrue(str_contains($showView, 'data-cmdb-toggle-all-cards="true"'), 'CI detail view has expand/collapse-all toggle');
        $this->assertTrue(str_contains($showView, 'id="ci-personal-assignment"'), 'CI detail view has personal assignment & history card');
        $this->assertTrue(str_contains($showView, 'all_tickets=1'), 'CI detail view supports Top-10 -> show all tickets toggle');
        $this->assertTrue(str_contains($showView, 'all_changes=1'), 'CI detail view supports Top-10 -> show all changes toggle');
        $this->assertTrue(str_contains($showView, 'all_relations=1'), 'CI detail view supports Top-10 -> show all relations toggle');
        $this->assertTrue(str_contains($showView, 'all_assignments=1'), 'CI detail view supports Top-10 -> show all assignments toggle');
        $this->assertEquals(
            preg_match_all('/<details\b/', $showView),
            preg_match_all('/<\/details>/', $showView),
            'CI detail view has balanced <details> tags',
        );

        $profileView = (string) file_get_contents($this->rootDir . '/views/profile/index.php');
        $this->assertTrue(str_contains($profileView, '/profile/location'), 'Profile view has voluntary self-service location form');
        $this->assertTrue(str_contains($profileView, 'common.profile.location_purpose_hint'), 'Profile view shows clear purpose notice');
        $this->assertTrue(str_contains($profileView, 'common.profile.assigned_devices_legend'), 'Profile view shows My Assigned Devices card');

        $deLoc = require $this->rootDir . '/lang/de/locations.php';
        $enLoc = require $this->rootDir . '/lang/en/locations.php';
        $this->assertEquals(array_keys($deLoc), array_keys($enLoc), 'DE and EN locations.php top-level sections match');

        $deJs = require $this->rootDir . '/lang/de/js.php';
        $enJs = require $this->rootDir . '/lang/en/js.php';
        $this->assertTrue(isset($deJs['locations']['modal']['create_title'], $enJs['locations']['modal']['create_title']), 'JS i18n keys for location modal present in DE & EN');

        $locJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/locations.js');
        $this->assertTrue(str_contains($locJs, 'overlay.style.display'), 'locations.js opens .app-modal-overlay via style.display compatible with forms.js');
        $this->assertTrue(str_contains($locJs, "root.addEventListener('click'"), 'locations.js uses event delegation for AJAX fullscreen pagination compatibility');

        $locView = (string) file_get_contents($this->rootDir . '/views/locations/index.php');
        $this->assertTrue(str_contains($locView, 'name="site_id"'), 'Locations view provides Site filter');
        $this->assertTrue(str_contains($locView, 'name="building_id"'), 'Locations view provides Building filter');
        $this->assertTrue(str_contains($locView, 'table_viewport_class('), 'Locations view attaches F-102 viewport card class');
        $this->assertTrue(str_contains($locView, 'table_viewport_attrs('), 'Locations view attaches F-102/F-121 viewport & fullscreen attributes');
        $this->assertTrue(str_contains($locView, "partials/pagination.php"), 'Locations view renders unified pagination bar with fullscreen toggle');

        $locCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/LocationController.php');
        $this->assertTrue(str_contains($locCtrl, "viewportKey:       'locations'"), 'LocationController configures locations viewportKey for F-102/F-121');
        $this->assertTrue(str_contains($locCtrl, 'fullscreenEnabled: true'), 'LocationController enables F-121 table fullscreen mode');
    }

    private function assertTrue(bool $cond, string $msg): void
    {
        if (!$cond) {
            throw new RuntimeException("Assertion failed (assertTrue): {$msg}");
        }
        $this->assertions++;
    }

    private function assertEquals(mixed $expected, mixed $actual, string $msg): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion failed (assertEquals): {$msg} — Expected: " . var_export($expected, true) . ", Actual: " . var_export($actual, true));
        }
        $this->assertions++;
    }

    /**
     * @param class-string<\Throwable> $exceptionClass
     */
    private function assertThrows(string $exceptionClass, callable $fn, string $msg): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $exceptionClass) {
                $this->assertions++;
                return;
            }
            throw new RuntimeException("Assertion failed (assertThrows): {$msg} — Expected {$exceptionClass}, got " . $e::class . ': ' . $e->getMessage());
        }
        throw new RuntimeException("Assertion failed (assertThrows): {$msg} — No exception thrown (expected {$exceptionClass})");
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new LocationAndPersonalCiAssignmentTest())->runAll();
}
