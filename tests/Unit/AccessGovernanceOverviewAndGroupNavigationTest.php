<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\ServiceCenterController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\Core\Request;
use App\Core\Response;
use App\DTOs\AccessGovernance\AccessGovernanceContextDto;
use App\DTOs\AssignUsersToRoleDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\Navigation\NavigationItemDto;
use App\Enums\AccessGovernanceEntityType;
use App\Enums\AccessGovernanceFindingSeverity;
use App\Enums\ServiceCenterSupportLevel;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\HttpRedirectException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CsatRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\AccessGovernanceService;
use App\Services\AuditLoggerService;
use App\Services\CustomGroupService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use App\Services\ServiceCenterService;
use App\Services\UserService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\F132FakeStatement')) {
    final class F132FakeStatement extends PDOStatement
    {
        private int $cursor = 0;

        /**
         * @param list<array<string, mixed>> $rows
         * @param ?callable $onExecute
         */
        public function __construct(
            private array $rows = [],
            private mixed $onExecute = null,
        ) {}

        public function execute(?array $params = null): bool
        {
            $this->cursor = 0;
            if (is_callable($this->onExecute)) {
                $result = ($this->onExecute)($params ?? []);
                if (is_array($result)) {
                    $this->rows = $result;
                }
            }
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            return $this->rows[$this->cursor++];
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if ($mode === PDO::FETCH_COLUMN) {
                $col = [];
                foreach ($this->rows as $row) {
                    $col[] = reset($row);
                }
                return $col;
            }
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            $row = array_values($this->rows[$this->cursor++]);
            return $row[$column] ?? false;
        }

        public function rowCount(): int
        {
            return count($this->rows);
        }
    }
}

if (!class_exists('Tests\Unit\F132FakePdo')) {
    final class F132FakePdo extends PDO
    {
        /** @var callable */
        private mixed $responder;
        private bool $inTx = false;
        private int $seq = 100;

        public function __construct(callable $responder)
        {
            $this->responder = $responder;
        }

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string|false { return (string) (++$this->seq); }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $rows = ($this->responder)($query, []);
            return new F132FakeStatement(is_array($rows) ? $rows : []);
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new F132FakeStatement([], function (array $params) use ($query): array {
                $rows = ($this->responder)($query, $params);
                return is_array($rows) ? $rows : [];
            });
        }
    }
}

/**
 * Unit- & Integrationstests für F-132:
 * Zugriffs- & Organisations-Governance-Übersicht (/admin/access-overview),
 * eigenständige Gruppenverwaltung (/admin/groups) und Inline-Auswirkungshinweise.
 */
final class AccessGovernanceOverviewAndGroupNavigationTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2027-01-01 12:00:00', new DateTimeZone('UTC'));
    }

    public function runAll(): void
    {
        LocaleContext::set('de');

        $this->testSummaryAndAllGovernanceFindings();
        $this->testEffectiveUserInspectorAndProvenance();
        $this->testEntityImpactReportsForAllEntityTypes();
        $this->testConfidentialServiceCenterFailClosedIsolation();
        $this->testCustomGroupUsageSummaryAndInlineImpactMaps();
        $this->testLegacyServiceCenterGroupsTabRedirectsToGroups();
        $this->testNavigationServiceIncludesOverviewAndGroups();
        $this->testBulkRoleAssignmentAndSecurityInvariants();
        $this->testViewsAndJsInvariants();

        echo "✅ [OK] AccessGovernanceOverviewAndGroupNavigationTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion failed: {$message} (erwartet: " . var_export($expected, true) . ", erhalten: " . var_export($actual, true) . ')'
            );
        }
    }

    private function createClock(): ClockInterface
    {
        $now = $this->now;
        return new class($now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    private function createSeededGovernanceService(): AccessGovernanceService
    {
        $wfJson = (string) json_encode([
            'steps' => [
                ['step_number' => 1, 'approver_source' => 'custom_group', 'custom_group_id' => 1],
                ['step_number' => 2, 'approver_source' => 'irm_position', 'position_id' => 3],
                ['step_number' => 3, 'approver_source' => 'role', 'role_slug' => 'teamlead'],
                ['step_number' => 4, 'approver_source' => 'user', 'user_id' => 2],
            ],
        ]);
        $bpStagesJson = (string) json_encode([
            [
                'key'   => 's1',
                'title' => 'Fachprüfung',
                'gates' => [
                    ['key' => 'g_dsb', 'title' => 'Datenschutz', 'assignee_type' => 'position', 'assignee_value' => '3'],
                    ['key' => 'g_tl', 'title' => 'IT-Leitung', 'assignee_type' => 'role', 'assignee_value' => 'teamlead'],
                ],
            ],
        ]);

        $pdo = new F132FakePdo(static function (string $sql) use ($wfJson, $bpStagesJson): array {
            $norm = preg_replace('/\s+/', ' ', trim($sql)) ?? $sql;

            if (str_contains($norm, 'FROM permissions WHERE requires_dual_control = 1')) {
                return [
                    ['slug' => 'user.manage'],
                    ['slug' => 'approval.override'],
                ];
            }
            if (str_contains($norm, 'FROM role_permissions rp')) {
                return [
                    ['role_id' => 2, 'slug' => 'user.view'],
                    ['role_id' => 2, 'slug' => 'sla.override'],
                    ['role_id' => 2, 'slug' => 'ticket.work'],
                    ['role_id' => 3, 'slug' => 'ticket.work'],
                    ['role_id' => 6, 'slug' => 'user.view'],
                    ['role_id' => 6, 'slug' => 'user.manage'],
                    ['role_id' => 6, 'slug' => 'sla.override'],
                    ['role_id' => 6, 'slug' => 'approval.override'],
                ];
            }
            if (str_contains($norm, 'FROM roles ORDER BY')) {
                return [
                    ['id' => 1, 'slug' => 'admin', 'name' => 'Administrator', 'description' => null, 'base_role' => 'admin', 'is_system' => 1],
                    ['id' => 2, 'slug' => 'teamlead', 'name' => 'Teamleitung', 'description' => null, 'base_role' => 'teamlead', 'is_system' => 1],
                    ['id' => 3, 'slug' => 'agent', 'name' => 'Bearbeiter', 'description' => null, 'base_role' => 'agent', 'is_system' => 1],
                    ['id' => 4, 'slug' => 'requester', 'name' => 'Melder', 'description' => null, 'base_role' => 'requester', 'is_system' => 1],
                    ['id' => 5, 'slug' => 'revisor', 'name' => 'Revisor', 'description' => null, 'base_role' => 'revisor', 'is_system' => 1],
                    ['id' => 6, 'slug' => 'custom_priv', 'name' => 'Sonder-Admin', 'description' => null, 'base_role' => 'teamlead', 'is_system' => 0],
                ];
            }
            if (str_contains($norm, 'FROM users u')) {
                return [
                    ['id' => 1, 'username' => 'admin', 'email' => 'admin@example.com', 'first_name' => 'Alice', 'last_name' => 'Admin', 'department' => 'IT', 'role_id' => 1, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'local', 'role_slug' => 'admin', 'base_role' => 'admin'],
                    ['id' => 2, 'username' => 'tl_bob', 'email' => 'bob@example.com', 'first_name' => 'Bob', 'last_name' => 'Teamlead', 'department' => 'IT', 'role_id' => 2, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'ldap', 'role_slug' => 'teamlead', 'base_role' => 'teamlead'],
                    ['id' => 3, 'username' => 'ag_clara', 'email' => 'clara@example.com', 'first_name' => 'Clara', 'last_name' => 'Agent', 'department' => 'IT', 'role_id' => 3, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'local', 'role_slug' => 'agent', 'base_role' => 'agent'],
                    ['id' => 4, 'username' => 'req_dan', 'email' => 'dan@example.com', 'first_name' => 'Dan', 'last_name' => 'Requester', 'department' => 'HR', 'role_id' => 4, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'local', 'role_slug' => 'requester', 'base_role' => 'requester'],
                    ['id' => 5, 'username' => 'rev_eva', 'email' => 'eva@example.com', 'first_name' => 'Eva', 'last_name' => 'Revisor', 'department' => 'Audit', 'role_id' => 5, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'local', 'role_slug' => 'revisor', 'base_role' => 'revisor'],
                    ['id' => 6, 'username' => 'tl_no_mandate', 'email' => 'frank@example.com', 'first_name' => 'Frank', 'last_name' => 'NoMandate', 'department' => 'IT', 'role_id' => 2, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'local', 'role_slug' => 'teamlead', 'base_role' => 'teamlead'],
                    ['id' => 7, 'username' => 'inactive_user', 'email' => 'gina@example.com', 'first_name' => 'Gina', 'last_name' => 'Inactive', 'department' => 'IT', 'role_id' => 3, 'is_active' => 0, 'is_anonymized' => 0, 'auth_source' => 'local', 'role_slug' => 'agent', 'base_role' => 'agent'],
                ];
            }
            if (str_contains($norm, 'FROM permission_grant_requests')) {
                return [['target_user_id' => 3]];
            }
            if (str_contains($norm, 'FROM custom_groups')) {
                return [
                    ['id' => 1, 'slug' => 'it-ops', 'name' => 'IT Betrieb', 'description' => 'Operatives Team', 'is_active' => 1],
                    ['id' => 2, 'slug' => 'empty-approvers', 'name' => 'Leere Freigeber', 'description' => 'Ohne Mitglieder', 'is_active' => 1],
                    ['id' => 3, 'slug' => 'legacy-group', 'name' => 'Altgruppe', 'description' => 'Deaktiviert', 'is_active' => 0],
                ];
            }
            if (str_contains($norm, 'FROM custom_group_members')) {
                return [
                    ['group_id' => 1, 'user_id' => 2],
                    ['group_id' => 1, 'user_id' => 3],
                ];
            }
            if (str_contains($norm, 'FROM service_centers ORDER BY')) {
                return [
                    ['id' => 1, 'slug' => 'it-desk', 'name' => 'IT Service Desk', 'code_prefix' => 'IT', 'support_level' => 'first_level', 'is_confidential' => 0, 'is_active' => 1],
                    ['id' => 2, 'slug' => 'hr-secret', 'name' => 'Personal Vertraulich', 'code_prefix' => 'HR', 'support_level' => 'second_level', 'is_confidential' => 1, 'is_active' => 1],
                    ['id' => 3, 'slug' => 'facility', 'name' => 'Facility Management', 'code_prefix' => 'FM', 'support_level' => 'first_level', 'is_confidential' => 0, 'is_active' => 1],
                ];
            }
            if (str_contains($norm, 'FROM service_center_users')) {
                return [
                    ['service_center_id' => 1, 'user_id' => 2, 'member_role' => 'lead', 'source' => 'ldap'],
                    ['service_center_id' => 1, 'user_id' => 3, 'member_role' => 'lead', 'source' => 'manual'],
                    ['service_center_id' => 1, 'user_id' => 4, 'member_role' => 'agent', 'source' => 'manual'],
                    ['service_center_id' => 3, 'user_id' => 3, 'member_role' => 'agent', 'source' => 'irm'],
                ];
            }
            if (str_contains($norm, 'FROM service_center_groups')) {
                return [
                    ['service_center_id' => 1, 'group_type' => 'custom', 'custom_group_id' => 1, 'ldap_group_name' => null, 'member_role' => 'agent'],
                    ['service_center_id' => 1, 'group_type' => 'custom', 'custom_group_id' => 2, 'ldap_group_name' => null, 'member_role' => 'agent'],
                    ['service_center_id' => 3, 'group_type' => 'custom', 'custom_group_id' => 3, 'ldap_group_name' => null, 'member_role' => 'agent'],
                    ['service_center_id' => 1, 'group_type' => 'ldap', 'custom_group_id' => null, 'ldap_group_name' => 'SG-IT-Desk', 'member_role' => 'agent'],
                ];
            }
            if (str_contains($norm, 'FROM ldap_group_mappings')) {
                return [
                    ['id' => 1, 'group_name' => 'SG-IT-Leads', 'target_role_id' => 2, 'target_service_center_id' => 1, 'target_member_role' => 'lead', 'priority' => 10],
                    ['id' => 2, 'group_name' => 'SG-SuperAdmins', 'target_role_id' => 6, 'target_service_center_id' => 2, 'target_member_role' => 'agent', 'priority' => 20],
                ];
            }
            if (str_contains($norm, 'FROM org_positions')) {
                return [
                    ['id' => 1, 'name' => 'IT-Leitung', 'code' => 'POS-IT-01', 'department' => 'IT', 'supervisor_position_id' => null, 'is_active' => 1],
                    ['id' => 2, 'name' => 'Systemadministration', 'code' => 'POS-IT-02', 'department' => 'IT', 'supervisor_position_id' => 1, 'is_active' => 1],
                    ['id' => 3, 'name' => 'Datenschutzbeauftragter', 'code' => 'POS-DSB', 'department' => 'Legal', 'supervisor_position_id' => 1, 'is_active' => 1],
                    ['id' => 4, 'name' => 'Altstelle Einkauf', 'code' => 'POS-OLD', 'department' => 'Finance', 'supervisor_position_id' => null, 'is_active' => 0],
                ];
            }
            if (str_contains($norm, 'FROM user_positions')) {
                return [
                    ['user_id' => 1, 'position_id' => 1, 'is_primary' => 1, 'valid_from' => '2026-01-01', 'valid_until' => null],
                    ['user_id' => 2, 'position_id' => 2, 'is_primary' => 1, 'valid_from' => '2026-01-01', 'valid_until' => null],
                    ['user_id' => 3, 'position_id' => 4, 'is_primary' => 0, 'valid_from' => '2026-01-01', 'valid_until' => null],
                ];
            }
            if (str_contains($norm, 'FROM irm_entitlements e')) {
                return [
                    ['id' => 1, 'ci_id' => 1, 'name' => 'SA Rolle Teamleitung', 'identifier' => 'role:teamlead', 'provisioning_type' => 'internal_serviceanker', 'provisioning_target' => 'role:teamlead', 'is_active' => 1, 'ci_name' => 'ServiceAnker Portal'],
                    ['id' => 2, 'ci_id' => 1, 'name' => 'SA Gruppe IT Betrieb', 'identifier' => 'group:it-ops', 'provisioning_type' => 'internal_serviceanker', 'provisioning_target' => 'group:it-ops', 'is_active' => 1, 'ci_name' => 'ServiceAnker Portal'],
                    ['id' => 3, 'ci_id' => 1, 'name' => 'SA Center IT Lead', 'identifier' => 'service_center:it-desk:lead', 'provisioning_type' => 'internal_serviceanker', 'provisioning_target' => 'service_center:it-desk:lead', 'is_active' => 1, 'ci_name' => 'ServiceAnker Portal'],
                ];
            }
            if (str_contains($norm, 'FROM position_entitlements')) {
                return [
                    ['position_id' => 2, 'entitlement_id' => 1],
                    ['position_id' => 2, 'entitlement_id' => 2],
                    ['position_id' => 2, 'entitlement_id' => 3],
                ];
            }
            if (str_contains($norm, 'FROM irm_provisioning_connectors')) {
                return [['is_active' => 1]];
            }
            if (str_contains($norm, 'FROM user_deputies')) {
                return [
                    ['id' => 1, 'user_id' => 2, 'deputy_user_id' => 3, 'valid_from' => '2026-01-01 00:00:00', 'valid_until' => '2028-01-01 00:00:00', 'is_active' => 1, 'reason' => 'Urlaub'],
                    ['id' => 2, 'user_id' => 2, 'deputy_user_id' => 7, 'valid_from' => null, 'valid_until' => null, 'is_active' => 1, 'reason' => 'Inaktiv'],
                    ['id' => 3, 'user_id' => 2, 'deputy_user_id' => 4, 'valid_from' => null, 'valid_until' => null, 'is_active' => 1, 'reason' => 'Unzulässige Rolle'],
                ];
            }
            if (str_contains($norm, 'FROM service_catalog_items')) {
                return [
                    ['id' => 1, 'name' => 'Software-Bestellung', 'is_active' => 1, 'default_service_center_id' => 1, 'workflow_definition' => $wfJson],
                ];
            }
            if (str_contains($norm, 'FROM change_templates')) {
                return [
                    ['id' => 1, 'name' => 'Standard-Release', 'is_active' => 1, 'workflow_definition' => $wfJson],
                ];
            }
            if (str_contains($norm, 'FROM app_procurement_blueprints')) {
                return [
                    ['id' => 1, 'name' => 'SaaS Onboarding', 'is_active' => 1, 'default_service_center_id' => 1, 'allowed_service_center_ids_json' => '[1,3]', 'stages_definition_json' => $bpStagesJson],
                ];
            }
            if (str_contains($norm, 'FROM routing_rules')) {
                return [['id' => 1, 'name' => 'IT Auto-Route', 'target_service_center_id' => 1, 'is_active' => 1]];
            }
            if (str_contains($norm, 'FROM category_service_centers')) {
                return [['service_center_id' => 1, 'id' => 1, 'name' => 'Arbeitsplatz', 'scope' => 'both']];
            }
            if (str_contains($norm, 'FROM mail_center_profiles')) {
                return [['service_center_id' => 1, 'transfer_notification_mode' => 'agents']];
            }
            if (str_contains($norm, 'FROM ticket_collaborations')) {
                return [['target_custom_group_id' => 1, 'cnt' => 1]];
            }
            if (str_contains($norm, 'FROM configuration_items')) {
                return [
                    [
                        'id'                             => 1,
                        'ci_number'                      => 'CI-SW-001',
                        'name'                           => 'ServiceAnker Portal',
                        'status'                         => 'operational',
                        'owner_id'                       => 2,
                        'business_owner_id'              => 1,
                        'access_manager_id'              => null,
                        'business_owner_position_id'     => 3,
                        'technical_owner_position_id'    => null,
                        'access_manager_position_id'     => null,
                        'first_level_service_center_id'  => 1,
                        'second_level_service_center_id' => 2,
                    ],
                    [
                        'id'                             => 2,
                        'ci_number'                      => 'CI-SW-002',
                        'name'                           => 'ERP System',
                        'status'                         => 'operational',
                        'owner_id'                       => 3,
                        'business_owner_id'              => 2,
                        'access_manager_id'              => null,
                        'business_owner_position_id'     => 4,
                        'technical_owner_position_id'    => null,
                        'access_manager_position_id'     => null,
                        'first_level_service_center_id'  => 1,
                        'second_level_service_center_id' => null,
                    ],
                ];
            }

            return [];
        });

        $now = $this->now;
        $makeUser = static fn(int $id, int $roleId, UserRole $role, string $roleName, string $roleSlug, string $username, string $email, string $first, string $last, string $dept, string $auth = 'local'): User => new User(
            id:                  $id,
            roleId:              $roleId,
            role:                $role,
            roleName:            $roleName,
            username:            $username,
            email:               $email,
            passwordHash:        'x',
            firstName:           $first,
            lastName:            $last,
            department:          $dept,
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            authSource:          $auth,
            roleSlug:            $roleSlug,
        );
        $userModels = [
            1 => $makeUser(1, 1, UserRole::ADMIN, 'Administrator', 'admin', 'admin', 'admin@example.com', 'Alice', 'Admin', 'IT'),
            2 => $makeUser(2, 2, UserRole::TEAMLEAD, 'Teamleitung', 'teamlead', 'tl_bob', 'bob@example.com', 'Bob', 'Teamlead', 'IT', 'ldap'),
            3 => $makeUser(3, 3, UserRole::AGENT, 'Bearbeiter', 'agent', 'ag_clara', 'clara@example.com', 'Clara', 'Agent', 'IT'),
            4 => $makeUser(4, 4, UserRole::REQUESTER, 'Melder', 'requester', 'req_dan', 'dan@example.com', 'Dan', 'Requester', 'HR'),
            5 => $makeUser(5, 5, UserRole::REVISOR, 'Revisor', 'revisor', 'rev_eva', 'eva@example.com', 'Eva', 'Revisor', 'Audit'),
        ];

        $userRepo = new class($pdo, $userModels) extends UserRepository {
            /** @param array<int, User> $models */
            public function __construct(PDO $pdo, private array $models) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->models[$id] ?? null; }
        };

        $scModels = [
            1 => new ServiceCenter(id: 1, slug: 'it-desk', codePrefix: 'IT', name: 'IT Service Desk', isConfidential: false, isActive: true, createdAt: $now, updatedAt: $now, supportLevel: ServiceCenterSupportLevel::FIRST_LEVEL),
            2 => new ServiceCenter(id: 2, slug: 'hr-secret', codePrefix: 'HR', name: 'Personal Vertraulich', isConfidential: true, isActive: true, createdAt: $now, updatedAt: $now, supportLevel: ServiceCenterSupportLevel::SECOND_LEVEL),
            3 => new ServiceCenter(id: 3, slug: 'facility', codePrefix: 'FM', name: 'Facility Management', isConfidential: false, isActive: true, createdAt: $now, updatedAt: $now, supportLevel: ServiceCenterSupportLevel::FIRST_LEVEL),
        ];

        $scRepo = new class($pdo, $scModels) extends ServiceCenterRepository {
            /** @param array<int, ServiceCenter> $models */
            public function __construct(PDO $pdo, private array $models) { parent::__construct($pdo); }
            public function findCentersForUser(int $userId): array
            {
                return match ($userId) {
                    2       => [$this->models[1]],
                    3       => [$this->models[1], $this->models[3]],
                    default => [],
                };
            }
        };

        return new AccessGovernanceService($pdo, $this->createClock(), $scRepo, $userRepo);
    }

    private function makeAdminCtx(): AccessGovernanceContextDto
    {
        return new AccessGovernanceContextDto(
            actorUserId:      1,
            actorRoleSlug:    'admin',
            actorPermissions: ['user.view', 'service_center.manage', 'service_center.view_all', 'audit.view', 'system.settings'],
            actorIsRevisor:   false,
        );
    }

    private function testSummaryAndAllGovernanceFindings(): void
    {
        $service = $this->createSeededGovernanceService();
        $summary = $service->buildSummary($this->makeAdminCtx());

        $this->assertSame(7, $summary->stats['users_total'], 'Gesamtzahl Benutzer korrekt');
        $this->assertSame(6, $summary->stats['users_active'], 'Aktive Benutzer korrekt');
        $this->assertSame(1, $summary->stats['users_external'], 'Externe Benutzer (LDAP) korrekt');
        $this->assertSame(3, $summary->stats['roles_privileged_4ap'], '4AP-privilegierte Rollen (admin, revisor, custom_priv) erkannt');
        $this->assertSame(1, $summary->stats['pending_dual_control'], 'Offene 4AP-Anträge korrekt');
        $this->assertSame(3, $summary->stats['service_centers_total'], 'Admin sieht alle 3 Service-Center');
        $this->assertSame(1, $summary->stats['service_centers_confidential'], '1 vertrauliches SC gezählt');
        $this->assertSame(true, $summary->stats['internal_connector_active'], 'Aktiver interner ServiceAnker-Konnektor erkannt');
        $this->assertSame(0, $summary->hiddenConfidentialCenterCount, 'Admin hat 0 ausgeblendete vertrauliche Center');

        $codes = array_map(static fn($f): string => $f->code, $summary->findings);
        foreach ([
            'sc_without_agents',
            'sc_without_lead',
            'sc_lead_without_rbac_perms',
            'sc_non_staff_member',
            'sc_multi_source_membership',
            'role_lead_perms_without_sc_mandate',
            'position_vacant_referenced',
            'position_inactive_referenced',
            'group_empty_referenced',
            'group_inactive_referenced',
            'ldap_mapping_privileged_role',
            'ldap_mapping_confidential_sc',
            'deputy_inactive_or_ineligible',
        ] as $expectedCode) {
            $this->assert(in_array($expectedCode, $codes, true), "Governance-Befund '{$expectedCode}' wurde erkannt");
        }

        $this->assertSame(AccessGovernanceFindingSeverity::CRITICAL, $summary->findings[0]->severity, 'Befunde nach Schweregrad sortiert (Critical zuerst)');
    }

    private function testEffectiveUserInspectorAndProvenance(): void
    {
        $service = $this->createSeededGovernanceService();
        $adminCtx = $this->makeAdminCtx();

        $bob = $service->inspectUser($adminCtx, 2);
        $this->assertSame('Bob Teamlead', $bob->user->fullName(), 'User-Inspektor lädt Bob korrekt');
        $this->assertSame(true, $bob->hasLeadScopedPermissions, 'Bob hat Leitungsrechte (sla.override)');
        $this->assertSame(false, $bob->isRolePrivileged4ap, 'Teamlead ist ohne 4AP-Rechte nicht privilegiert');
        $this->assertSame(1, count($bob->serviceCenters), 'Bob hat 1 effektives Service-Center');
        $this->assertSame('lead', $bob->serviceCenters[0]['effective_role'], 'Effektive SC-Rolle von Bob ist lead');
        $this->assertSame(false, $bob->serviceCenters[0]['has_rbac_lead_mismatch'], 'Bob hat keinen RBAC-Lead-Mismatch');
        $this->assertSame(2, count($bob->serviceCenters[0]['sources']), 'Bob zeigt beide Quellen (Direkt LDAP + Gruppe IT Betrieb)');
        $this->assertSame(1, count($bob->positions), 'Bob hat 1 aktive Position');
        $this->assertSame('Alice Admin', $bob->positions[0]['supervisor_user_name'], 'Vorgesetzte Person aus übergeordneter Stelle aufgelöst');
        $this->assertSame(3, $bob->positions[0]['entitlement_count'], 'Sollkonzept-Umfang der Stelle korrekt');
        $this->assertSame(3, count($bob->deputiesOfUser), 'Alle 3 Stellvertreter-Einträge von Bob sichtbar');
        $effectiveDeputies = array_values(array_filter($bob->deputiesOfUser, static fn(array $d): bool => $d['is_effective']));
        $this->assertSame(1, count($effectiveDeputies), 'Genau 1 Stellvertretung (Clara) ist wirksam');
        $this->assert(count($bob->responsibilities) >= 2, 'CMDB- und direkte Workflow-Verantwortlichkeiten von Bob erfasst');

        $clara = $service->inspectUser($adminCtx, 3);
        $this->assertSame(1, $clara->pendingDualControlCount, 'Offener 4AP-Antrag für Clara sichtbar');
        $this->assertSame(2, count($clara->serviceCenters), 'Clara ist in SC 1 und SC 3');
        $sc1Row = null;
        foreach ($clara->serviceCenters as $sc) {
            if ($sc['id'] === 1) {
                $sc1Row = $sc;
                break;
            }
        }
        $this->assert($sc1Row !== null && $sc1Row['has_rbac_lead_mismatch'] === true, 'Fähigkeit × Mandat Mismatch für Clara in SC 1 erkannt');
        $this->assertSame(1, count($clara->principalsRepresentedByUser), 'Clara vertritt Bob (umgekehrte Richtung)');
    }

    private function testEntityImpactReportsForAllEntityTypes(): void
    {
        $service = $this->createSeededGovernanceService();
        $adminCtx = $this->makeAdminCtx();

        $roleReport = $service->buildEntityImpact($adminCtx, AccessGovernanceEntityType::ROLE, 2);
        $this->assertSame('/admin/roles/2/permissions', $roleReport->adminEditUrl, 'Rollen-Edit-Link korrekt');
        $this->assert($roleReport->totalReferenceCount >= 5, 'Rolle teamlead zeigt Benutzer, Workflows, Blueprint, LDAP & IRM-Konnektor');

        $groupReport = $service->buildEntityImpact($adminCtx, AccessGovernanceEntityType::GROUP, 1);
        $this->assertSame('/admin/groups', $groupReport->adminEditUrl, 'Gruppen-Edit-Link zeigt auf /admin/groups');
        $this->assert($groupReport->totalReferenceCount >= 4, 'Gruppe IT Betrieb zeigt SC, Ticket-/Change-Vorlagen, IRM-Ziel & Kollaboration');

        $scReport = $service->buildEntityImpact($adminCtx, AccessGovernanceEntityType::SERVICE_CENTER, 1);
        $this->assertSame('/admin/service-centers', $scReport->adminEditUrl, 'SC-Edit-Link korrekt');
        $this->assert($scReport->totalReferenceCount >= 6, 'SC 1 zeigt Gruppen, LDAP, Vorlage, Routing, Blueprint, Kategorie, Mail, CMDB & IRM');

        $pos2Report = $service->buildEntityImpact($adminCtx, AccessGovernanceEntityType::POSITION, 2);
        $this->assertSame('/irm/positions/2', $pos2Report->adminEditUrl, 'Stellen-Edit-Link bei aktivem IRM korrekt');
        $hasFeedbackConsequence = false;
        foreach ($pos2Report->changeConsequences as $c) {
            if (str_contains($c, 'Rückkopplung')) {
                $hasFeedbackConsequence = true;
                break;
            }
        }
        $this->assert($hasFeedbackConsequence, 'Rückkopplungs-Hinweis bei ServiceAnker-Konnektor im Stellen-Sollkonzept vorhanden');

        $pos3Report = $service->buildEntityImpact($adminCtx, AccessGovernanceEntityType::POSITION, 3);
        $this->assert(count($pos3Report->findings) >= 1, 'Vakante referenzierte Stelle 3 liefert Befund im Impact-Bericht');

        $ctxIrmOff = new AccessGovernanceContextDto(1, 'admin', ['system.settings'], false, irmModuleEnabled: false);
        $pos2Off = $service->buildEntityImpact($ctxIrmOff, AccessGovernanceEntityType::POSITION, 2);
        $this->assertSame('/admin/settings/positions/2', $pos2Off->adminEditUrl, 'Stellen-Edit-Link bei inaktivem IRM nutzt /admin/settings/positions/{id}');
    }

    private function testConfidentialServiceCenterFailClosedIsolation(): void
    {
        $service = $this->createSeededGovernanceService();

        $scopedCtx = new AccessGovernanceContextDto(
            actorUserId:      2,
            actorRoleSlug:    'teamlead',
            actorPermissions: ['user.view', 'sla.override'],
            actorIsRevisor:   false,
        );

        $summary = $service->buildSummary($scopedCtx);
        $this->assertSame(1, $summary->hiddenConfidentialCenterCount, 'Vertrauliches SC 2 wird für unberechtigten Teamlead ausgeblendet');
        $this->assertSame(2, $summary->stats['service_centers_total'], 'Teamlead sieht nur 2 offene Service-Center');
        foreach ($summary->findings as $f) {
            $this->assert(
                !($f->entityType === AccessGovernanceEntityType::SERVICE_CENTER && $f->entityId === 2),
                'Kein Befund des vertraulichen SC 2 leakt an unberechtigten Teamlead'
            );
        }

        $selectors = $service->getSelectorOptions($scopedCtx);
        $scSelectorIds = array_map(static fn(array $o): int => $o['id'], $selectors['service_centers']);
        $this->assert(!in_array(2, $scSelectorIds, true), 'Vertrauliches SC 2 fehlt im Dropdown für unberechtigten Teamlead');

        $blocked = false;
        try {
            $service->buildEntityImpact($scopedCtx, AccessGovernanceEntityType::SERVICE_CENTER, 2);
        } catch (AuthorizationException $e) {
            $blocked = true;
        }
        $this->assert($blocked, 'Direktabruf auf vertrauliches SC 2 wirft AuthorizationException (403)');

        $revisorCtx = new AccessGovernanceContextDto(
            actorUserId:      5,
            actorRoleSlug:    'revisor',
            actorPermissions: ['user.view', 'audit.view'],
            actorIsRevisor:   true,
        );
        $revSummary = $service->buildSummary($revisorCtx);
        $this->assertSame(0, $revSummary->hiddenConfidentialCenterCount, 'Revisor sieht alle Service-Center inkl. vertraulicher Center');
        $revSc2 = $service->buildEntityImpact($revisorCtx, AccessGovernanceEntityType::SERVICE_CENTER, 2);
        $this->assertSame('Personal Vertraulich', $revSc2->entityTitle, 'Revisor kann Impact-Bericht des vertraulichen SC 2 lesen');
    }

    private function testCustomGroupUsageSummaryAndInlineImpactMaps(): void
    {
        $service = $this->createSeededGovernanceService();
        $adminCtx = $this->makeAdminCtx();

        $usage = $service->getCustomGroupUsageSummary($adminCtx);
        $this->assert(isset($usage[1], $usage[2], $usage[3]), 'Verwendungsübersicht für alle 3 Gruppen vorhanden');
        $this->assertSame(1, count($usage[1]['service_centers']), 'Gruppe 1 hängt an 1 SC');
        $this->assertSame(1, count($usage[1]['ticket_templates']), 'Gruppe 1 hängt an 1 Ticket-Vorlage');
        $this->assertSame(1, count($usage[1]['change_templates']), 'Gruppe 1 hängt an 1 Change-Vorlage');
        $this->assertSame(1, count($usage[1]['irm_entitlements']), 'Gruppe 1 hängt an 1 IRM-Konnektor-Ziel');
        $this->assertSame(1, $usage[1]['active_collaborations'], 'Gruppe 1 hat 1 aktive Ticket-Zuarbeit');
        $this->assertSame(false, $usage[1]['has_warning'], 'Aktive besetzte Gruppe 1 hat keine Warnung');
        $this->assertSame(true, $usage[2]['has_warning'], 'Leere referenzierte Gruppe 2 meldet Warnung');
        $this->assertSame(true, $usage[3]['has_warning'], 'Inaktive referenzierte Gruppe 3 meldet Warnung');

        $roleInline = $service->getInlineImpactMap($adminCtx, AccessGovernanceEntityType::ROLE);
        $this->assert(isset($roleInline[2]) && $roleInline[2]->referenceCount >= 4, 'Inline-Impact für Rolle teamlead befüllt');

        $posInline = $service->getInlineImpactMap($adminCtx, AccessGovernanceEntityType::POSITION);
        $this->assert(isset($posInline[3]) && $posInline[3]->warningCount >= 1, 'Inline-Impact für vakante Position 3 meldet Warnung');
    }

    private function testLegacyServiceCenterGroupsTabRedirectsToGroups(): void
    {
        $pdo = new F132FakePdo(static fn(): array => []);
        $prevHandler = Response::$redirectHandler;
        $redirectedTo = null;
        Response::$redirectHandler = static function (string $url, int $statusCode = 302) use (&$redirectedTo): never {
            $redirectedTo = $url;
            throw new HttpRedirectException($url, $statusCode);
        };

        $prevGet = $_GET ?? [];
        $prevServer = $_SERVER ?? [];
        try {
            $userRepo = new UserRepository($pdo);
            $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $this->createClock());
            $ctrl = new ServiceCenterController(
                serviceCenterService:       new ServiceCenterService($pdo, new ServiceCenterRepository($pdo), $userRepo, $auditLogger, $this->createClock()),
                userRepository:             $userRepo,
                csatRepository:             new CsatRepository($pdo),
                customGroupService:         new CustomGroupService($pdo, new CustomGroupRepository($pdo), $auditLogger, $this->createClock()),
                ldapGroupMappingRepository: new LdapGroupMappingRepository($pdo),
            );

            $_GET = ['tab' => 'groups'];
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/admin/service-centers?tab=groups';
            $req = new Request();

            $caught = false;
            try {
                $ctrl->index($req);
            } catch (HttpRedirectException $e) {
                $caught = true;
            }
            $this->assert($caught && $redirectedTo === '/admin/groups', 'Legacy-URL /admin/service-centers?tab=groups leitet auf /admin/groups weiter');
        } finally {
            $_GET = $prevGet;
            $_SERVER = $prevServer;
            Response::$redirectHandler = $prevHandler;
        }
    }

    private function testNavigationServiceIncludesOverviewAndGroups(): void
    {
        $_ENV['MODULE_IRM_ENABLED'] = 'true';
        $_ENV['MODULE_SCIM_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        try {
            $nav = new NavigationService(permissionChecker: static fn(string $p): bool => true);
            $groups = $nav->buildForContext(new NavigationContextDto('/admin/access-overview', '', 'admin', 1, false, 2));
            $uaGroup = null;
            foreach ($groups as $g) {
                if ($g->id === 'users-access') {
                    $uaGroup = $g;
                    break;
                }
            }
            $this->assert($uaGroup !== null && $uaGroup->isOpen, 'users-access Gruppe ist auf /admin/access-overview geöffnet');
            $hrefs = array_map(static fn(NavigationItemDto $i): string => $i->href, $uaGroup->items);
            $this->assertSame('/admin/access-overview', $hrefs[0], 'Zugriffs-Übersicht steht an erster Stelle in Benutzer & Zugriff');
            $this->assert(in_array('/admin/groups', $hrefs, true), 'Benutzerdefinierte Gruppen (/admin/groups) sind in Benutzer & Zugriff verankert');

            $groupsOnGroups = $nav->buildForContext(new NavigationContextDto('/admin/groups', '', 'admin', 1));
            $uaOnGroups = null;
            foreach ($groupsOnGroups as $g) {
                if ($g->id === 'users-access') {
                    $uaOnGroups = $g;
                    break;
                }
            }
            $this->assert($uaOnGroups !== null && $uaOnGroups->isOpen, 'users-access Gruppe ist auf /admin/groups geöffnet');

            $revNav = new NavigationService(
                permissionChecker: static fn(string $p): bool => in_array($p, ['user.view', 'audit.view'], true)
            );
            $revGroups = $revNav->buildForContext(new NavigationContextDto('/admin/access-overview', '', 'revisor', 5, true));
            $revUa = null;
            foreach ($revGroups as $g) {
                if ($g->id === 'users-access') {
                    $revUa = $g;
                    break;
                }
            }
            $this->assert($revUa !== null, 'Revisor sieht Benutzer & Zugriff');
            $revHrefs = array_map(static fn(NavigationItemDto $i): string => $i->href, $revUa->items);
            $this->assert(in_array('/admin/access-overview', $revHrefs, true), 'Revisor sieht /admin/access-overview');
            $this->assert(in_array('/admin/groups', $revHrefs, true), 'Revisor sieht /admin/groups');
        } finally {
            unset($_ENV['MODULE_IRM_ENABLED'], $_ENV['MODULE_SCIM_ENABLED']);
            ModuleManagementService::clearCache();
        }
    }

    private function testBulkRoleAssignmentAndSecurityInvariants(): void
    {
        $nowStr = $this->now->format('Y-m-d H:i:s');
        $state = [
            'roles' => [
                1 => ['id' => 1, 'slug' => 'admin', 'name' => 'Administrator', 'description' => null, 'base_role' => 'admin', 'is_system' => 1, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'perms' => ['user.manage', 'role.manage', 'system.settings', 'ticket.view']],
                2 => ['id' => 2, 'slug' => 'agent', 'name' => 'Bearbeiter', 'description' => null, 'base_role' => 'agent', 'is_system' => 1, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'perms' => ['ticket.view', 'ticket.update']],
                3 => ['id' => 3, 'slug' => 'requester', 'name' => 'Melder', 'description' => null, 'base_role' => 'requester', 'is_system' => 1, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'perms' => ['ticket.view']],
                4 => ['id' => 4, 'slug' => 'delegated_mgr', 'name' => 'Benutzerverwalter', 'description' => null, 'base_role' => 'teamlead', 'is_system' => 0, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'perms' => ['ticket.view', 'ticket.update']],
                5 => ['id' => 5, 'slug' => 'custom_extra', 'name' => 'Sonderrolle', 'description' => null, 'base_role' => 'agent', 'is_system' => 0, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'perms' => ['ticket.view', 'cmdb.manage']],
                6 => ['id' => 6, 'slug' => 'revisor', 'name' => 'Revisor', 'description' => null, 'base_role' => 'revisor', 'is_system' => 1, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'perms' => ['audit.view']],
            ],
            'users' => [
                1 => ['id' => 1, 'role_id' => 1, 'username' => 'admin1', 'email' => 'a1@example.test', 'password_hash' => 'x', 'first_name' => 'Admin', 'last_name' => 'Eins', 'department' => 'IT', 'phone' => null, 'is_active' => 1, 'is_anonymized' => 0, 'anonymized_at' => null, 'failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => null, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'auth_source' => 'local'],
                2 => ['id' => 2, 'role_id' => 1, 'username' => 'admin2', 'email' => 'a2@example.test', 'password_hash' => 'x', 'first_name' => 'Admin', 'last_name' => 'Zwei', 'department' => 'IT', 'phone' => null, 'is_active' => 1, 'is_anonymized' => 0, 'anonymized_at' => null, 'failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => null, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'auth_source' => 'local'],
                3 => ['id' => 3, 'role_id' => 1, 'username' => 'admin3', 'email' => 'a3@example.test', 'password_hash' => 'x', 'first_name' => 'Admin', 'last_name' => 'Drei', 'department' => 'IT', 'phone' => null, 'is_active' => 1, 'is_anonymized' => 0, 'anonymized_at' => null, 'failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => null, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'auth_source' => 'local'],
                4 => ['id' => 4, 'role_id' => 3, 'username' => 'user4', 'email' => 'u4@example.test', 'password_hash' => 'x', 'first_name' => 'Max', 'last_name' => 'Muster', 'department' => 'HR', 'phone' => null, 'is_active' => 1, 'is_anonymized' => 0, 'anonymized_at' => null, 'failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => null, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'auth_source' => 'local'],
                5 => ['id' => 5, 'role_id' => 3, 'username' => 'user5', 'email' => 'u5@example.test', 'password_hash' => 'x', 'first_name' => 'Erika', 'last_name' => 'Beispiel', 'department' => 'IT', 'phone' => null, 'is_active' => 1, 'is_anonymized' => 0, 'anonymized_at' => null, 'failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => null, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'auth_source' => 'ldap'],
                6 => ['id' => 6, 'role_id' => 2, 'username' => 'agent6', 'email' => 'u6@example.test', 'password_hash' => 'x', 'first_name' => 'Agent', 'last_name' => 'Sechs', 'department' => 'IT', 'phone' => null, 'is_active' => 1, 'is_anonymized' => 0, 'anonymized_at' => null, 'failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => null, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'auth_source' => 'local'],
                7 => ['id' => 7, 'role_id' => 4, 'username' => 'mgr7', 'email' => 'm7@example.test', 'password_hash' => 'x', 'first_name' => 'Del', 'last_name' => 'Manager', 'department' => 'IT', 'phone' => null, 'is_active' => 1, 'is_anonymized' => 0, 'anonymized_at' => null, 'failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => null, 'created_at' => $nowStr, 'updated_at' => $nowStr, 'auth_source' => 'local'],
            ],
            'groups' => [
                4 => ['IT-Betrieb', 'CAB'],
                6 => ['IT-Betrieb'],
            ],
            'pending_grants' => [],
            'deputies_deactivated' => [],
            'audit_actions' => [],
        ];

        $pdo = new F132FakePdo(static function (string $sql, array $params) use (&$state): array {
            $norm = str_replace('`', '', preg_replace('/\s+/', ' ', trim($sql)) ?? $sql);

            if (str_contains($norm, 'INSERT INTO audit_logs')) {
                $state['audit_actions'][] = ($params[':entity_type'] ?? '') . ':' . ($params[':action'] ?? '');
                return [];
            }
            if (str_contains($norm, 'FROM permissions') && str_contains($norm, 'requires_dual_control')) {
                return [['slug' => 'audit.view_ip'], ['slug' => 'user.manage']];
            }
            if (str_contains($norm, 'FROM roles r') && str_contains($norm, 'WHERE r.id = :id')) {
                $rid = (int) ($params[':id'] ?? 0);
                if (!isset($state['roles'][$rid])) return [];
                $r = $state['roles'][$rid];
                unset($r['perms']);
                return [$r];
            }
            if (str_contains($norm, 'FROM permissions p') && str_contains($norm, 'role_permissions')) {
                $rid = (int) ($params[':role_id'] ?? 0);
                $perms = $state['roles'][$rid]['perms'] ?? [];
                return array_map(static fn(string $s): array => ['slug' => $s], $perms);
            }
            if (str_contains($norm, 'COUNT(DISTINCT u.id)') && str_contains($norm, "r.slug = 'admin'")) {
                $cnt = 0;
                foreach ($state['users'] as $u) {
                    if ($u['is_active'] === 1 && $u['is_anonymized'] === 0 && $u['role_id'] === 1) {
                        $cnt++;
                    }
                }
                return [['cnt' => $cnt]];
            }
            if (str_contains($norm, 'FROM users u') && str_contains($norm, 'WHERE u.id = :id')) {
                $uid = (int) ($params[':id'] ?? 0);
                if (!isset($state['users'][$uid])) return [];
                $u = $state['users'][$uid];
                $r = $state['roles'][$u['role_id']];
                $u['role_slug'] = $r['slug'];
                $u['role_name'] = $r['name'];
                $u['base_role'] = $r['base_role'];
                $u['is_system'] = $r['is_system'];
                return [$u];
            }
            if (str_contains($norm, 'FROM custom_group_members cgm')) {
                $rows = [];
                foreach ($params as $uidVal) {
                    $uid = (int) $uidVal;
                    foreach ($state['groups'][$uid] ?? [] as $gName) {
                        $rows[] = ['user_id' => $uid, 'name' => $gName];
                    }
                }
                return $rows;
            }
            if (str_contains($norm, 'UPDATE users') && str_contains($norm, 'SET role_id = :role_id')) {
                $uid = (int) ($params[':id'] ?? 0);
                $rid = (int) ($params[':role_id'] ?? 0);
                if (isset($state['users'][$uid])) {
                    $state['users'][$uid]['role_id'] = $rid;
                }
                return [];
            }
            if (str_contains($norm, 'UPDATE user_deputies')) {
                $state['deputies_deactivated'][] = (int) ($params[':deputy_user_id'] ?? 0);
                return [['deactivated' => 1]];
            }
            if (str_contains($norm, 'FROM permission_grant_requests') && str_contains($norm, 'target_user_id')) {
                $rid = (int) ($params[':role_id'] ?? 0);
                $uid = (int) ($params[':user_id'] ?? ($params[':target_user_id'] ?? 0));
                $key = "{$rid}:{$uid}";
                return isset($state['pending_grants'][$key]) ? [$state['pending_grants'][$key]] : [];
            }
            if (str_contains($norm, 'INSERT INTO permission_grant_requests')) {
                $rid = (int) ($params[':role_id'] ?? 0);
                $uid = (int) ($params[':target_user_id'] ?? 0);
                $key = "{$rid}:{$uid}";
                $state['pending_grants'][$key] = [
                    'id'                   => count($state['pending_grants']) + 1,
                    'role_id'              => $rid,
                    'permission_slug'      => null,
                    'grant_type'           => 'role_assignment',
                    'target_user_id'       => $uid,
                    'requested_by_user_id' => (int) ($params[':requested_by_user_id'] ?? 1),
                    'status'               => 'pending',
                    'reason'               => (string) ($params[':reason'] ?? ''),
                    'created_at'           => (string) ($params[':created_at'] ?? ''),
                    'updated_at'           => (string) ($params[':updated_at'] ?? ''),
                ];
                return [];
            }

            return [];
        });

        $userService = new UserService(
            pdo:                        $pdo,
            userRepository:             new UserRepository($pdo),
            roleRepository:             new RoleRepository($pdo),
            auditLogger:                new AuditLoggerService(new AuditLogRepository($pdo), $this->createClock()),
            clock:                      $this->createClock(),
            permissionRepository:       new PermissionRepository($pdo),
            permissionGrantRepository:  new PermissionGrantRequestRepository($pdo),
        );

        // 1. Sofortiger Rollenwechsel für mehrere Benutzer inkl. Gruppenmitglied (user4 in IT-Betrieb/CAB) & Skip bereits zugewiesener (agent6)
        $res1 = $userService->assignUsersToRole(new AssignUsersToRoleDto(
            roleId:        2,
            userIds:       [4, 5, 6],
            actorUserId:   1,
            ipAddress:     '127.0.0.1',
            userAgent:     'PHPUnit',
            actorBaseRole: UserRole::ADMIN,
        ));
        $this->assertSame(false, $res1->requiresDualControl, 'Standardrolle agent erfordert kein 4AP');
        $this->assertSame([4, 5], $res1->assignedUserIds, 'Benutzer 4 und 5 wurden auf Rolle agent gewechselt');
        $this->assertSame([6], $res1->skippedAlreadyInRoleUserIds, 'Bereits zugewiesener Benutzer 6 wird sauber übersprungen');
        $this->assertSame(1, $res1->usersInCustomGroupsCount, 'Gruppenmitgliedschaft von Benutzer 4 wird transparent gezählt');
        $this->assertSame(2, $state['users'][4]['role_id'], 'Rollenwechsel für Benutzer mit Gruppenmitgliedschaft erfolgreich persistiert');
        $this->assertSame(2, $state['users'][5]['role_id'], 'Rollenwechsel für Benutzer 5 erfolgreich persistiert');
        $this->assert(in_array('role:users_assigned', $state['audit_actions'], true), 'Sammel-Audit-Eintrag role:users_assigned geschrieben');

        // 2. Privilegierte Zielrolle (revisor / admin) erzeugt 4AP-Anträge statt Direktwechsel und dedupliziert Folgeaufrufe
        $res4ap = $userService->assignUsersToRole(new AssignUsersToRoleDto(
            roleId:        6,
            userIds:       [4, 5],
            actorUserId:   1,
            ipAddress:     '127.0.0.1',
            userAgent:     'PHPUnit',
            actorBaseRole: UserRole::ADMIN,
        ));
        $this->assertSame(true, $res4ap->requiresDualControl, 'Zielrolle revisor erzwingt 4AP');
        $this->assertSame([], $res4ap->assignedUserIds, 'Bei 4AP-Zielrolle kein sofortiger Rollenwechsel');
        $this->assertSame([4, 5], $res4ap->requestedDualControlUserIds, 'Zwei 4AP-Anträge erzeugt');
        $this->assertSame(2, $state['users'][4]['role_id'], 'Rolle von Benutzer 4 bleibt bis 4AP-Freigabe unverändert');

        $res4apDup = $userService->assignUsersToRole(new AssignUsersToRoleDto(
            roleId:        6,
            userIds:       [4, 5],
            actorUserId:   1,
            ipAddress:     '127.0.0.1',
            userAgent:     'PHPUnit',
            actorBaseRole: UserRole::ADMIN,
        ));
        $this->assertSame([], $res4apDup->requestedDualControlUserIds, 'Keine doppelten 4AP-Anträge bei Wiederholung');
        $this->assertSame([4, 5], $res4apDup->alreadyPendingUserIds, 'Bereits offene 4AP-Anträge werden ausgewiesen');

        // 3. MIN_ACTIVE_ADMINS = 2 über den gesamten Batch geschützt (3 Admins -> 2 gleichzeitig herabstufen verboten)
        $minAdminBlocked = false;
        try {
            $userService->assignUsersToRole(new AssignUsersToRoleDto(
                roleId:        2,
                userIds:       [2, 3],
                actorUserId:   1,
                ipAddress:     '127.0.0.1',
                userAgent:     'PHPUnit',
                actorBaseRole: UserRole::ADMIN,
            ));
        } catch (ValidationException) {
            $minAdminBlocked = true;
        }
        $this->assert($minAdminBlocked, 'Sammel-Herabstufung unter MIN_ACTIVE_ADMINS = 2 wird blockiert');
        $this->assertSame(1, $state['users'][2]['role_id'], 'Admin 2 bleibt nach geblocktem Batch unverändert Admin');
        $this->assertSame(1, $state['users'][3]['role_id'], 'Admin 3 bleibt nach geblocktem Batch unverändert Admin');

        // 1 von 3 Admins herabstufen ist zulässig (2 aktive Admins verbleiben)
        $resDemoteOne = $userService->assignUsersToRole(new AssignUsersToRoleDto(
            roleId:        2,
            userIds:       [3],
            actorUserId:   1,
            ipAddress:     '127.0.0.1',
            userAgent:     'PHPUnit',
            actorBaseRole: UserRole::ADMIN,
        ));
        $this->assertSame([3], $resDemoteOne->assignedUserIds, 'Herabstufung von 1 von 3 Admins erlaubt (2 verbleiben)');

        // 4. Stellvertreter-Bereinigung bei Wechsel zu requester (SA-M02)
        $resToReq = $userService->assignUsersToRole(new AssignUsersToRoleDto(
            roleId:        3,
            userIds:       [6],
            actorUserId:   1,
            ipAddress:     '127.0.0.1',
            userAgent:     'PHPUnit',
            actorBaseRole: UserRole::ADMIN,
        ));
        $this->assertSame([6], $resToReq->assignedUserIds, 'Wechsel zu requester für Benutzer 6 erfolgreich');
        $this->assert(in_array(6, $state['deputies_deactivated'], true), 'Aktive Stellvertretungen von Benutzer 6 bei Wechsel auf requester deaktiviert');

        // 5. Delegierte user.manage-Grenzen (Nicht-Admin mgr7): keine privilegierten Rollen, keine Selbständerung, Teilmengen-Parität
        $delegatedPrivBlocked = false;
        try {
            $userService->assignUsersToRole(new AssignUsersToRoleDto(
                roleId:           1,
                userIds:          [6],
                actorUserId:      7,
                ipAddress:        '127.0.0.1',
                userAgent:        'PHPUnit',
                actorBaseRole:    UserRole::TEAMLEAD,
                actorPermissions: ['ticket.view', 'ticket.update'],
            ));
        } catch (AuthorizationException) {
            $delegatedPrivBlocked = true;
        }
        $this->assert($delegatedPrivBlocked, 'Nicht-Admin darf keine privilegierte Rolle per Sammelzuweisung vergeben');

        $delegatedSelfBlocked = false;
        try {
            $userService->assignUsersToRole(new AssignUsersToRoleDto(
                roleId:           2,
                userIds:          [7],
                actorUserId:      7,
                ipAddress:        '127.0.0.1',
                userAgent:        'PHPUnit',
                actorBaseRole:    UserRole::TEAMLEAD,
                actorPermissions: ['ticket.view', 'ticket.update'],
            ));
        } catch (AuthorizationException) {
            $delegatedSelfBlocked = true;
        }
        $this->assert($delegatedSelfBlocked, 'Nicht-Admin darf seine eigene Rolle nicht per Sammelzuweisung ändern');

        $delegatedSubsetBlocked = false;
        try {
            $userService->assignUsersToRole(new AssignUsersToRoleDto(
                roleId:           5,
                userIds:          [6],
                actorUserId:      7,
                ipAddress:        '127.0.0.1',
                userAgent:        'PHPUnit',
                actorBaseRole:    UserRole::TEAMLEAD,
                actorPermissions: ['ticket.view', 'ticket.update'],
            ));
        } catch (AuthorizationException) {
            $delegatedSubsetBlocked = true;
        }
        $this->assert($delegatedSubsetBlocked, 'Nicht-Admin darf keine Rolle mit Rechten außerhalb des eigenen Umfangs zuweisen');

        $resDelegatedOk = $userService->assignUsersToRole(new AssignUsersToRoleDto(
            roleId:           2,
            userIds:          [6],
            actorUserId:      7,
            ipAddress:        '127.0.0.1',
            userAgent:        'PHPUnit',
            actorBaseRole:    UserRole::TEAMLEAD,
            actorPermissions: ['ticket.view', 'ticket.update'],
        ));
        $this->assertSame([6], $resDelegatedOk->assignedUserIds, 'Delegierter Nicht-Admin darf reguläre Teilmengen-Rolle zuweisen');
    }

    private function testViewsAndJsInvariants(): void
    {
        $root = dirname(__DIR__, 2);

        $overviewView = (string) file_get_contents($root . '/views/admin/access_overview/index.php');
        $this->assert(!str_contains($overviewView, '<script') && !str_contains($overviewView, '<style'), 'access_overview View frei von Inline-Script/Style');
        $this->assert(str_contains($overviewView, 'table_footer.php'), 'access_overview View bindet einheitliche Tabellen-Fußleiste ein');
        $this->assert(str_contains($overviewView, '/documentation/admin?doc=ADMIN_MANUAL.md'), 'access_overview View verlinkt direkt auf Handbuch-Wirkungsmatrix');

        $groupsView = (string) file_get_contents($root . '/views/admin/groups/index.php');
        $this->assert(!str_contains($groupsView, '<script') && !str_contains($groupsView, '<style'), 'groups View frei von Inline-Script/Style');
        $this->assert(str_contains($groupsView, 'data-admin-custom-groups="true"'), 'groups View trägt ES6-Modul-Anchor');
        $this->assert(str_contains($groupsView, '/admin/access-overview?tab=impact&entity=group&id='), 'groups View enthält Impact-Sprunglink');

        $scView = (string) file_get_contents($root . '/views/admin/service_centers/index.php');
        $this->assert(str_contains($scView, 'href="/admin/groups"'), 'Service-Center-View verlinkt auf eigenständiges /admin/groups');
        $this->assert(!str_contains($scView, 'id="tab-sc-groups"'), 'Doppelter Gruppen-Tab aus Service-Center-View entfernt');
        $posGroupsTab = strpos($scView, 'data-sc-agents-tab="groups"');
        $posDirectTab = strpos($scView, 'data-sc-agents-tab="direct"');
        $this->assert($posGroupsTab !== false && $posDirectTab !== false && $posGroupsTab < $posDirectTab, 'Im SC-Zuweisungsmodal steht der Tab „Gruppen & LDAP“ vor „Direkte Bearbeiter“');

        $usersView = (string) file_get_contents($root . '/views/admin/users.php');
        $this->assert(!str_contains($usersView, 'enums.auth_source.label.local'), 'users.php enthält keinen unaufgelösten Key enums.auth_source.label.local');
        $this->assert(str_contains($usersView, "admin.users.source_local") && str_contains($usersView, "admin.users.source_oidc") && str_contains($usersView, "admin.users.source_scim"), 'users.php nutzt vollständige Quellen-Labels (Lokal, LDAP, OIDC/SSO, SCIM)');

        $rolesView = (string) file_get_contents($root . '/views/admin/roles.php');
        $this->assert(!str_contains($rolesView, '<script') && !str_contains($rolesView, '<style'), 'roles.php frei von Inline-Script/Style');
        $this->assert(str_contains($rolesView, 'data-admin-users-rbac="true"'), 'roles.php bindet das ES6-Modul admin_users_rbac.js über den Anchor ein');
        $this->assert(str_contains($rolesView, 'id="modal-assign-role-users"') && str_contains($rolesView, 'data-role-assign-users='), 'roles.php enthält Modal und Auslöser für Mehrfach-Benutzerzuweisung');

        $routesPhp = (string) file_get_contents($root . '/app/Config/routes.php');
        $this->assert(str_contains($routesPhp, "'/admin/roles/{id}/users'") && str_contains($routesPhp, "'assignUsers'") && str_contains($routesPhp, "'can:user.manage'"), 'Route POST /admin/roles/{id}/users ist über can:user.manage abgesichert');

        $groupsJs = (string) file_get_contents($root . '/public/assets/js/modules/admin_groups.js');
        $this->assert(str_contains($groupsJs, 'export function initAdminCustomGroups'), 'admin_groups.js exportiert initAdminCustomGroups');
        $this->assert(!str_contains($groupsJs, 'label: u.name') && !str_contains($groupsJs, 'meta: u.email'), 'admin_groups.js erhält das DualListPicker-Schema {id, name, email, role, roleKey}');

        // Alle in admin_groups.js und admin_users_rbac.js referenzierten i18n-Schlüssel müssen in lang/de/js.php und lang/en/js.php existieren
        $jsDe = require $root . '/lang/de/js.php';
        $jsEn = require $root . '/lang/en/js.php';
        $rbacJs = (string) file_get_contents($root . '/public/assets/js/modules/admin_users_rbac.js');
        $this->assert(str_contains($rbacJs, 'initRoleAssignUsersModal') && str_contains($rbacJs, 'DualListPicker'), 'admin_users_rbac.js implementiert initRoleAssignUsersModal mit DualListPicker');

        foreach (['admin_groups.js' => $groupsJs, 'admin_users_rbac.js' => $rbacJs] as $jsName => $jsSource) {
            preg_match_all("/\bt\(\s*'([^']+)'/", $jsSource, $keyMatches);
            $usedKeys = array_values(array_unique($keyMatches[1] ?? []));
            $this->assert(count($usedKeys) >= 4, "{$jsName} nutzt i18n-Schlüssel");
            foreach ($usedKeys as $dotKey) {
                $parts = explode('.', $dotKey);
                $valDe = $jsDe;
                $valEn = $jsEn;
                foreach ($parts as $p) {
                    $valDe = is_array($valDe) && array_key_exists($p, $valDe) ? $valDe[$p] : null;
                    $valEn = is_array($valEn) && array_key_exists($p, $valEn) ? $valEn[$p] : null;
                }
                $this->assert(is_string($valDe) && $valDe !== '', "JS-i18n-Key '{$dotKey}' ({$jsName}) existiert in lang/de/js.php");
                $this->assert(is_string($valEn) && $valEn !== '', "JS-i18n-Key '{$dotKey}' ({$jsName}) existiert in lang/en/js.php");
            }
        }
    }
}
