<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use Database\Seeds\DatabaseSeeder;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/database/seeds/DatabaseSeeder.php';

final class SelectiveSeedingTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-021: Selektives Seeding im Deployment (Core vs. Testdaten)...\n";

        $this->testCoreOnlySeedingInitializesRolesAndAdminOnly();
        $this->testCoreOnlySeedingIsIdempotent();
        $this->testTestDataSeedingInitializesFullEnvironment();
        $this->testTestDataSeedingIsIdempotent();
        $this->testCustomAdminPasswordIsApplied();

        echo "✅ [OK] SelectiveSeedingTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testCoreOnlySeedingInitializesRolesAndAdminOnly(): void
    {
        $mockPdo = new MockSeederPdo();
        $logs = [];
        $logger = static function (string $msg) use (&$logs): void {
            $logs[] = $msg;
        };

        $stats = DatabaseSeeder::run($mockPdo, withTestData: false, adminPassword: null, logger: $logger);

        // 1. Rollen & Berechtigungen
        $this->assertSame(6, count($mockPdo->roles), 'Core-Modus: Exakt 6 ITIL-Rollen');
        $this->assertSame(1, $mockPdo->roles['admin']['is_system'] ?? 0, 'Core-Modus: admin ist Systemrolle (is_system=1)');
        $this->assertSame('admin', $mockPdo->roles['admin']['base_role'] ?? '', 'Core-Modus: admin base_role synchronisiert');
        $this->assertSame('revisor', $mockPdo->roles['revisor']['base_role'] ?? '', 'Core-Modus: revisor base_role synchronisiert');
        $this->assertSame(136, count($mockPdo->permissions), 'Core-Modus: Alle 136 Berechtigungen synchronisiert');
        $this->assertSame(1, $mockPdo->permissions['user.manage']['requires_dual_control'] ?? 0, 'Core-Modus: user.manage 4AP-Flag aktiv');
        $this->assertSame(1, $mockPdo->permissions['system.settings']['requires_dual_control'] ?? 0, 'Core-Modus: system.settings 4AP-Flag aktiv');
        $this->assertTrue(count($mockPdo->rolePermissions) >= 150, 'Core-Modus: Vollständige Rollen-Berechtigungs-Matrix verknüpft');

        // 2. Benutzer: Zwei Admin-Konten ('admin' & 'admin2' für das 4-Augen-Prinzip)
        $this->assertSame(2, count($mockPdo->users), 'Core-Modus: Genau 2 Admin-Benutzer angelegt');
        $this->assertTrue(isset($mockPdo->users['admin']), 'Core-Modus: admin-Konto vorhanden');
        $this->assertTrue(isset($mockPdo->users['admin2']), 'Core-Modus: admin2-Konto vorhanden');
        $this->assertFalse(isset($mockPdo->users['agent']), 'Core-Modus: agent-Konto NICHT angelegt');
        $this->assertFalse(isset($mockPdo->users['requester']), 'Core-Modus: requester-Konto NICHT angelegt');
        $this->assertFalse(isset($mockPdo->users['revisor']), 'Core-Modus: revisor-Konto NICHT angelegt');

        // 3. Audit-Log
        $this->assertSame(2, count($mockPdo->auditLogs), 'Core-Modus: 2 Audit-Logs für admin & admin2 angelegt');

        // 4. Service-Center
        $this->assertSame(3, count($mockPdo->serviceCenters), 'Core-Modus: 3 Standard-Service-Center');
        $this->assertSame(2, count($mockPdo->serviceCenterUsers), 'Core-Modus: 2 SC-Zuweisungen (admin & admin2)');

        // 5. System-Vorlagen & SLAs
        $this->assertSame(7, count($mockPdo->catalogItems), 'Core-Modus: 7 Service-Katalog- & Incident-Vorlagen');
        $this->assertSame(4, count($mockPdo->slaProfiles), 'Core-Modus: 4 Standard-SLA-Profile');

        // 6. Testdaten dürfen NICHT existieren!
        $this->assertSame(0, count($mockPdo->tickets), 'Core-Modus: Keine Beispiel-Tickets');
        $this->assertSame(0, count($mockPdo->ticketComments), 'Core-Modus: Keine Ticket-Kommentare');
        $this->assertSame(0, count($mockPdo->cis), 'Core-Modus: Keine CMDB-Assets');
        $this->assertSame(0, count($mockPdo->knownErrors), 'Core-Modus: Keine KEDB-Einträge');
        $this->assertSame(0, count($mockPdo->kbArticles), 'Core-Modus: Keine KB-Artikel');

        $this->assertSame(0, $stats['with_test_data'], 'Statistik weist Core-Modus aus');
    }

    private function testCoreOnlySeedingIsIdempotent(): void
    {
        $mockPdo = new MockSeederPdo();

        // Erstlauf
        DatabaseSeeder::run($mockPdo, withTestData: false);

        // Zweitlauf
        $stats2 = DatabaseSeeder::run($mockPdo, withTestData: false);

        $this->assertSame(2, count($mockPdo->users), 'Core-Idempotenz: Weiterhin genau 2 Admin-Benutzer');
        $this->assertSame(6, count($mockPdo->roles), 'Core-Idempotenz: Weiterhin genau 6 Rollen');
        $this->assertSame(0, count($mockPdo->tickets), 'Core-Idempotenz: Weiterhin 0 Tickets');
        $this->assertSame(0, $stats2['users_created'], 'Zweitlauf legt 0 neue Benutzer an');
    }

    private function testTestDataSeedingInitializesFullEnvironment(): void
    {
        $mockPdo = new MockSeederPdo();

        $stats = DatabaseSeeder::run($mockPdo, withTestData: true);

        // 1. Alle 7 Benutzer (2 Admins + 5 Rollen)
        $this->assertSame(7, count($mockPdo->users), 'Testdaten-Modus: 7 Benutzerkonten (inkl. 2 Admins)');
        $this->assertTrue(isset($mockPdo->users['admin']), 'admin vorhanden');
        $this->assertTrue(isset($mockPdo->users['admin2']), 'admin2 vorhanden');
        $this->assertTrue(isset($mockPdo->users['revisor']), 'revisor vorhanden');
        $this->assertTrue(isset($mockPdo->users['teamlead']), 'teamlead vorhanden');
        $this->assertTrue(isset($mockPdo->users['agent']), 'agent vorhanden');
        $this->assertTrue(isset($mockPdo->users['approver']), 'approver vorhanden');
        $this->assertTrue(isset($mockPdo->users['requester']), 'requester vorhanden');

        // 2. Tickets & Kommentare
        $this->assertSame(2, count($mockPdo->tickets), 'Testdaten-Modus: 2 Beispiel-Tickets');
        $this->assertTrue(isset($mockPdo->tickets['INC-2026-00001']), 'INC-2026-00001 vorhanden');
        $this->assertTrue(isset($mockPdo->tickets['SRQ-2026-00002']), 'SRQ-2026-00002 vorhanden');
        $this->assertSame(3, count($mockPdo->ticketComments), 'Testdaten-Modus: 3 Kommentare');

        // 3. CMDB Assets
        $this->assertTrue(count($mockPdo->cis) >= 4, 'Testdaten-Modus: Mindestens 4 CMDB-Assets');
        $this->assertTrue(isset($mockPdo->cis['CI-SRV-001']), 'CI-SRV-001 vorhanden');
        $this->assertTrue(isset($mockPdo->cis['CI-DB-001']), 'CI-DB-001 vorhanden');
        $this->assertTrue(isset($mockPdo->cis['CI-NET-001']), 'CI-NET-001 vorhanden');
        $this->assertTrue(isset($mockPdo->cis['CI-GW-001']), 'CI-GW-001 vorhanden');

        // 4. KEDB & KB
        $this->assertSame(1, count($mockPdo->knownErrors), 'Testdaten-Modus: 1 KEDB-Eintrag');
        $this->assertTrue(isset($mockPdo->knownErrors['KEDB-2026-0001']), 'KEDB-2026-0001 vorhanden');
        $this->assertSame(2, count($mockPdo->kbArticles), 'Testdaten-Modus: 2 KB-Artikel');

        $this->assertSame(1, $stats['with_test_data'], 'Statistik weist Testdaten-Modus aus');
    }

    private function testTestDataSeedingIsIdempotent(): void
    {
        $mockPdo = new MockSeederPdo();

        DatabaseSeeder::run($mockPdo, withTestData: true);
        DatabaseSeeder::run($mockPdo, withTestData: true);

        $this->assertSame(7, count($mockPdo->users), 'Testdaten-Idempotenz: Genau 7 Benutzer');
        $this->assertSame(2, count($mockPdo->tickets), 'Testdaten-Idempotenz: Genau 2 Tickets');
        $this->assertTrue(count($mockPdo->cis) >= 4, 'Testdaten-Idempotenz: CIs vorhanden');
        $this->assertSame(1, count($mockPdo->knownErrors), 'Testdaten-Idempotenz: Genau 1 KEDB-Eintrag');
        $this->assertSame(2, count($mockPdo->kbArticles), 'Testdaten-Idempotenz: Genau 2 KB-Artikel');
    }

    private function testCustomAdminPasswordIsApplied(): void
    {
        $mockPdo = new MockSeederPdo();
        $customPassword = 'SecureAdminSecret2026!';

        DatabaseSeeder::run($mockPdo, withTestData: false, adminPassword: $customPassword);

        $this->assertTrue(isset($mockPdo->users['admin']), 'Admin angelegt');
        $this->assertTrue(isset($mockPdo->users['admin2']), 'Zweiter Admin angelegt');
        $storedHash = $mockPdo->users['admin']['password_hash'];
        $storedHash2 = $mockPdo->users['admin2']['password_hash'];
        $this->assertTrue(password_verify($customPassword, $storedHash), 'Individuelles Admin-Initialpasswort wurde korrekt gehasht');
        $this->assertTrue(password_verify($customPassword, $storedHash2), 'Individuelles Admin-Initialpasswort wurde auch für admin2 korrekt gehasht');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion failed: [{$message}] Erwartet " . var_export($expected, true) . ", erhalten " . var_export($actual, true));
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: [{$message}] Erwartet true, erhalten false");
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed: [{$message}] Erwartet false, erhalten true");
        }
    }
}

if (!class_exists('Tests\Unit\MockSeederPdo')) {
    final class MockSeederPdo extends PDO
    {
        public array $roles = [];
        public array $permissions = [];
        public array $rolePermissions = [];
        public array $users = [];
        public array $auditLogs = [];
        public array $serviceCenters = [];
        public array $serviceCenterUsers = [];
        public array $catalogItems = [];
        public array $tickets = [];
        public array $ticketComments = [];
        public array $slaProfiles = [];
        public array $holidays = [];
        public array $routingRules = [];
        public array $slaPauses = [];
        public array $subtasks = [];
        public array $cis = [];
        public array $ciRelationships = [];
        public array $knownErrors = [];
        public array $kbArticles = [];

        public int $nextId = 1;
        public int $lastInsertId = 0;
        public bool $inTx = false;

        public function __construct() {}

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }

        public function lastInsertId(?string $name = null): string
        {
            return (string) $this->lastInsertId;
        }

        public function prepare(string $query, array $options = []): PDOStatement
        {
            return new MockSeederStatement($this, $query);
        }

        public function query(string $query, ?int $fetchMode = null, mixed $classname = null, mixed $constructorArgs = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $stmt = new MockSeederStatement($this, $query);
            $stmt->execute();
            return $stmt;
        }

        public function p(?array $params, string $key): mixed
        {
            if ($params === null) return null;
            $colon = str_starts_with($key, ':') ? $key : ':' . $key;
            $uncolon = ltrim($key, ':');
            return $params[$colon] ?? ($params[$uncolon] ?? null);
        }

        public function handleExecute(string $sql, ?array $params, mixed &$scalarResult, ?array &$lastResult): void
        {
            $sql = trim($sql);

            // Table existence checks
            if (str_starts_with($sql, 'SELECT 1 FROM `') && str_contains($sql, 'WHERE 1 = 0')) {
                $scalarResult = 1;
                return;
            }

            // 1. Roles
            if (str_contains($sql, 'SELECT `id` FROM `roles` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->roles[$slug]) ? $this->roles[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `roles`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->roles[$slug] = [
                    'id'          => $this->nextId,
                    'slug'        => $slug,
                    'name'        => (string) $this->p($params, 'name'),
                    'description' => (string) $this->p($params, 'description'),
                ];
                $this->lastInsertId = $this->nextId;
                return;
            }
            if (str_contains($sql, 'UPDATE `roles` SET `is_system` = 1')) {
                $slug = (string) $this->p($params, 'slug');
                if (isset($this->roles[$slug])) {
                    $this->roles[$slug]['is_system'] = 1;
                    $this->roles[$slug]['base_role'] = (string) $this->p($params, 'base_role');
                }
                return;
            }
            if (str_contains($sql, 'UPDATE `roles` SET `base_role` = \'asset_manager\'')) {
                if (isset($this->roles['asset_manager'])) {
                    $this->roles['asset_manager']['base_role'] = 'asset_manager';
                }
                return;
            }
            if (str_contains($sql, 'UPDATE `roles` SET')) {
                $slug = (string) $this->p($params, 'slug');
                if (isset($this->roles[$slug])) {
                    $this->roles[$slug]['name'] = (string) $this->p($params, 'name');
                    $this->roles[$slug]['description'] = (string) $this->p($params, 'description');
                }
                return;
            }
            if (str_contains($sql, 'SELECT `slug`, `id` FROM `roles`')) {
                $map = [];
                foreach ($this->roles as $slug => $data) {
                    $map[$slug] = $data['id'];
                }
                $lastResult = $map;
                return;
            }

            // 2. Permissions
            if (str_contains($sql, 'SELECT `id` FROM `permissions` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->permissions[$slug]) ? $this->permissions[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `permissions`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->permissions[$slug] = [
                    'id'          => $this->nextId,
                    'slug'        => $slug,
                    'module'      => (string) $this->p($params, 'module'),
                    'description' => (string) $this->p($params, 'description'),
                ];
                $this->lastInsertId = $this->nextId;
                return;
            }
            if (str_contains($sql, 'UPDATE `permissions` SET `requires_dual_control` = 1')) {
                $slug = (string) $this->p($params, 'slug');
                if (isset($this->permissions[$slug])) {
                    $this->permissions[$slug]['requires_dual_control'] = 1;
                }
                return;
            }
            if (str_contains($sql, 'UPDATE `permissions` SET')) {
                $slug = (string) $this->p($params, 'slug');
                if (isset($this->permissions[$slug])) {
                    $this->permissions[$slug]['module'] = (string) $this->p($params, 'module');
                    $this->permissions[$slug]['description'] = (string) $this->p($params, 'description');
                }
                return;
            }
            if (str_contains($sql, 'SELECT `slug`, `id` FROM `permissions`')) {
                $map = [];
                foreach ($this->permissions as $slug => $data) {
                    $map[$slug] = $data['id'];
                }
                $lastResult = $map;
                return;
            }

            // 3. Role Permissions
            if (str_contains($sql, 'SELECT 1 FROM `role_permissions` WHERE `role_id` = :role_id AND `permission_id` = :permission_id')) {
                $key = ((string) $this->p($params, 'role_id')) . '_' . ((string) $this->p($params, 'permission_id'));
                $scalarResult = isset($this->rolePermissions[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `role_permissions`')) {
                $key = ((string) $this->p($params, 'role_id')) . '_' . ((string) $this->p($params, 'permission_id'));
                $this->rolePermissions[$key] = true;
                return;
            }

            // 4. Users & Audit
            if (str_contains($sql, 'SELECT `id` FROM `users` WHERE `username` = :username')) {
                $username = (string) $this->p($params, 'username');
                $scalarResult = isset($this->users[$username]) ? $this->users[$username]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `users`')) {
                $username = (string) $this->p($params, 'username');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->users[$username] = [
                    'id'            => $this->nextId,
                    'role_id'       => (int) $this->p($params, 'role_id'),
                    'username'      => $username,
                    'email'         => (string) $this->p($params, 'email'),
                    'password_hash' => (string) $this->p($params, 'password_hash'),
                    'first_name'    => (string) $this->p($params, 'first_name'),
                    'last_name'     => (string) $this->p($params, 'last_name'),
                    'department'    => (string) $this->p($params, 'department'),
                ];
                return;
            }
            if (str_contains($sql, 'INSERT INTO `audit_logs`')) {
                $this->nextId++;
                $this->auditLogs[] = [
                    'id'        => $this->nextId,
                    'entity_id' => (int) $this->p($params, 'entity_id'),
                    'values'    => (string) $this->p($params, 'new_values'),
                ];
                return;
            }

            // 5. Service Centers
            if (str_contains($sql, 'SELECT `id` FROM `service_centers` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->serviceCenters[$slug]) ? $this->serviceCenters[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `service_centers`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->serviceCenters[$slug] = [
                    'id'   => (int) ($this->p($params, 'id') ?: $this->nextId),
                    'slug' => $slug,
                    'name' => (string) $this->p($params, 'name'),
                ];
                return;
            }
            if (str_contains($sql, 'UPDATE `service_centers` SET')) {
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `service_center_users`')) {
                $key = ((string) $this->p($params, 'sc_id')) . '_' . ((string) $this->p($params, 'user_id'));
                $scalarResult = isset($this->serviceCenterUsers[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `service_center_users`')) {
                $key = ((string) $this->p($params, 'sc_id')) . '_' . ((string) $this->p($params, 'user_id'));
                $this->serviceCenterUsers[$key] = true;
                return;
            }
            if (str_contains($sql, 'FROM `users` u') && str_contains($sql, 'JOIN `roles` r')) {
                $uIds = [];
                foreach ($this->users as $u) {
                    $uIds[] = $u['id'];
                }
                $lastResult = $uIds;
                return;
            }

            // 6. Service Catalog
            if (str_contains($sql, 'SELECT `id` FROM `service_catalog_items` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->catalogItems[$slug]) ? $this->catalogItems[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `service_catalog_items`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->catalogItems[$slug] = [
                    'id'   => $this->nextId,
                    'slug' => $slug,
                    'name' => (string) $this->p($params, 'name'),
                ];
                return;
            }
            if (str_contains($sql, 'UPDATE `service_catalog_items` SET')) {
                return;
            }

            // 7. Tickets & Comments
            if (str_contains($sql, 'SELECT COUNT(*) FROM `tickets`')) {
                $scalarResult = count($this->tickets);
                return;
            }
            if (str_contains($sql, 'SELECT `username`, `id` FROM `users`')) {
                $map = [];
                foreach ($this->users as $u => $d) {
                    $map[$u] = $d['id'];
                }
                $lastResult = $map;
                return;
            }
            if (str_contains($sql, 'SELECT `slug`, `id` FROM `service_catalog_items`')) {
                $map = [];
                foreach ($this->catalogItems as $s => $d) {
                    $map[$s] = $d['id'];
                }
                $lastResult = $map;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `tickets`')) {
                $num = (string) $this->p($params, 'ticket_number');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->tickets[$num] = [
                    'id'            => $this->nextId,
                    'ticket_number' => $num,
                    'type'          => (string) $this->p($params, 'type'),
                    'title'         => (string) $this->p($params, 'title'),
                ];
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ticket_comments`')) {
                $this->nextId++;
                $this->ticketComments[] = [
                    'id'        => $this->nextId,
                    'ticket_id' => (int) $this->p($params, 'ticket_id'),
                    'body'      => (string) $this->p($params, 'body'),
                ];
                return;
            }

            // 8. SLA Profiles & Routing
            if (str_contains($sql, 'SELECT `id` FROM `sla_profiles` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->slaProfiles[$slug]) ? $this->slaProfiles[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `sla_profiles`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->slaProfiles[$slug] = [
                    'id'       => $this->nextId,
                    'slug'     => $slug,
                    'priority' => (string) $this->p($params, 'priority'),
                ];
                return;
            }
            if (str_contains($sql, 'UPDATE `sla_profiles` SET')) {
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `sla_calendar_holidays`')) {
                $scalarResult = false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `sla_calendar_holidays`')) {
                $this->holidays[] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `routing_rules`')) {
                $scalarResult = false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `routing_rules`')) {
                $this->routingRules[] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT `priority`, `id` FROM `sla_profiles`')) {
                $map = [];
                foreach ($this->slaProfiles as $s) {
                    $map[$s['priority']] = $s['id'];
                }
                $lastResult = $map;
                return;
            }
            if (str_contains($sql, 'UPDATE `tickets` SET `sla_profile_id`')) {
                return;
            }
            if (str_contains($sql, 'SELECT `id` FROM `tickets` WHERE `ticket_number` =')) {
                $scalarResult = 2;
                return;
            }
            if (str_contains($sql, 'SELECT COUNT(*) FROM `sla_pauses`')) {
                $scalarResult = count($this->slaPauses);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `sla_pauses`')) {
                $this->slaPauses[] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT COUNT(*) FROM `ticket_subtasks`')) {
                $scalarResult = count($this->subtasks);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ticket_subtasks`')) {
                $this->subtasks[] = $params;
                return;
            }

            // 9. CMDB
            if (str_contains($sql, 'SELECT COUNT(*) FROM `configuration_items`')) {
                $scalarResult = count($this->cis);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `configuration_items`')) {
                $num = (string) $this->p($params, 'ci_number');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->cis[$num] = [
                    'id'   => $this->nextId,
                    'name' => (string) $this->p($params, 'name'),
                ];
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ci_relationships`')) {
                $this->ciRelationships[] = $params;
                return;
            }

            // 10. KEDB
            if (str_contains($sql, 'SELECT COUNT(*) FROM `known_errors`')) {
                $scalarResult = count($this->knownErrors);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `known_errors`')) {
                $num = (string) $this->p($params, 'num');
                $this->knownErrors[$num] = $params;
                return;
            }

            // 11. KB
            if (str_contains($sql, 'SELECT COUNT(*) FROM `kb_articles`')) {
                $scalarResult = count($this->kbArticles);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `kb_articles`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->kbArticles[$slug] = $params;
                return;
            }
        }
    }
}

if (!class_exists('Tests\Unit\MockSeederStatement')) {
    final class MockSeederStatement extends PDOStatement
    {
        private MockSeederPdo $pdo;
        private string $sql;
        private ?array $lastResult = null;
        private mixed $scalarResult = null;

        public function __construct(MockSeederPdo $pdo, string $sql)
        {
            $this->pdo = $pdo;
            $this->sql = trim($sql);
        }

        public function execute(?array $params = null): bool
        {
            $this->lastResult = null;
            $this->scalarResult = null;
            $this->pdo->handleExecute($this->sql, $params, $this->scalarResult, $this->lastResult);
            return true;
        }

        public function fetchColumn(?int $column = 0): mixed
        {
            return $this->scalarResult;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed $class = null, mixed $constructorArgs = null, mixed ...$args): array
        {
            if ($mode === PDO::FETCH_KEY_PAIR) {
                return $this->lastResult ?? [];
            }
            if ($mode === PDO::FETCH_COLUMN) {
                return array_values($this->lastResult ?? []);
            }
            return $this->lastResult ?? [];
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (is_array($this->lastResult) && !empty($this->lastResult)) {
                return reset($this->lastResult);
            }
            return false;
        }
    }
}
