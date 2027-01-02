<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\DataPackageExecutionRequestDto;
use App\DTOs\DataPackageExportRequestDto;
use App\Enums\DataAccessAction;
use App\Enums\DataPackageFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportJobStatus;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use App\Enums\SystemModule;
use App\Exceptions\AuthorizationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\DataAccessPolicyRepository;
use App\Repositories\ImportJobRepository;
use App\Repositories\RoleRepository;
use App\Services\DataAccessPolicyService;
use App\Services\DataPackageService;
use App\Services\ModuleManagementService;
use App\Services\ImportExport\CmdbImportExportHandler;
use App\Services\ImportExport\ContractImportExportHandler;
use App\Services\ImportExport\DataPackageArchiveCodec;
use App\Services\ImportExport\ImportExportRegistry;
use App\Services\ImportExport\IrmImportExportHandler;
use App\Services\ImportExport\KnowledgeImportExportHandler;
use App\Services\ImportExport\LocationImportExportHandler;
use App\Services\ImportExport\ServiceDeskImportExportHandler;
use App\Services\ImportExport\UserImportExportHandler;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\F136TransactionalPdo')) {
    /**
     * Transaktionaler In-Memory-PDO-Mock mit echtem Rollback-Snapshot & Savepoints für F-136.
     */
    final class F136TransactionalPdo extends PDO
    {
        /** @var array<string, array<int, array<string, mixed>>> */
        public array $tables = [];
        /** @var array<string, int> */
        private array $autoInc = [];
        public int $lastId = 0;
        public bool $inTx = false;
        /** @var array{tables: array, autoInc: array, lastId: int}|null */
        private ?array $txSnapshot = null;
        /** @var array<string, array{tables: array, autoInc: array, lastId: int}> */
        private array $savepoints = [];

        public function __construct() {}

        public function getAttribute(int $attribute): mixed
        {
            if ($attribute === PDO::ATTR_DRIVER_NAME) {
                return 'mysql';
            }
            return null;
        }

        public function beginTransaction(): bool
        {
            $this->inTx = true;
            $this->txSnapshot = [
                'tables'  => $this->tables,
                'autoInc' => $this->autoInc,
                'lastId'  => $this->lastId,
            ];
            $this->savepoints = [];
            return true;
        }

        public function commit(): bool
        {
            $this->inTx = false;
            $this->txSnapshot = null;
            $this->savepoints = [];
            return true;
        }

        public function rollBack(): bool
        {
            if ($this->txSnapshot !== null) {
                $this->tables = $this->txSnapshot['tables'];
                $this->autoInc = $this->txSnapshot['autoInc'];
                $this->lastId = $this->txSnapshot['lastId'];
            }
            $this->inTx = false;
            $this->txSnapshot = null;
            $this->savepoints = [];
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function exec(string $statement): int|false
        {
            $s = trim($statement);
            if (preg_match('/^SAVEPOINT\s+([a-zA-Z0-9_]+)$/i', $s, $m)) {
                $this->savepoints[$m[1]] = [
                    'tables'  => $this->tables,
                    'autoInc' => $this->autoInc,
                    'lastId'  => $this->lastId,
                ];
                return 0;
            }
            if (preg_match('/^ROLLBACK TO SAVEPOINT\s+([a-zA-Z0-9_]+)$/i', $s, $m)) {
                if (isset($this->savepoints[$m[1]])) {
                    $snap = $this->savepoints[$m[1]];
                    $this->tables = $snap['tables'];
                    $this->autoInc = $snap['autoInc'];
                    $this->lastId = $snap['lastId'];
                }
                return 0;
            }
            if (preg_match('/^RELEASE SAVEPOINT\s+([a-zA-Z0-9_]+)$/i', $s, $m)) {
                unset($this->savepoints[$m[1]]);
                return 0;
            }
            return 0;
        }

        public function lastInsertId(?string $name = null): string
        {
            return (string) $this->lastId;
        }

        public function seedRow(string $table, array $row): int
        {
            if (!isset($row['id'])) {
                $this->autoInc[$table] = ($this->autoInc[$table] ?? 0) + 1;
                $id = $this->autoInc[$table];
            } else {
                $id = (int) $row['id'];
                $this->autoInc[$table] = max($this->autoInc[$table] ?? 0, $id);
            }
            unset($row['id']);
            $this->tables[$table][$id] = ['id' => $id] + $row;
            return $id;
        }

        public function seedJoinRow(string $table, array $row): void
        {
            $this->tables[$table][] = $row;
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $stmt = $this->prepare($query);
            $stmt->execute([]);
            return $stmt;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new class($this, $query) extends PDOStatement {
                /** @var list<array<string, mixed>> */
                private array $rows = [];
                private int $cursor = 0;

                public function __construct(private F136TransactionalPdo $pdo, private string $sql) {}

                public function execute(?array $params = null): bool
                {
                    $this->rows = $this->pdo->dispatch($this->sql, $params ?? []);
                    $this->cursor = 0;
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
                    $rest = array_slice($this->rows, $this->cursor);
                    $this->cursor = count($this->rows);
                    return $rest;
                }

                public function fetchColumn(?int $column = 0): mixed
                {
                    if (!isset($this->rows[$this->cursor])) {
                        return false;
                    }
                    $row = array_values($this->rows[$this->cursor++]);
                    return $row[$column ?? 0] ?? false;
                }
            };
        }

        /**
         * @param array<string, mixed> $params
         * @return list<array<string, mixed>>
         */
        public function dispatch(string $sql, array $params): array
        {
            $s = preg_replace('/\s+/', ' ', trim($sql)) ?? trim($sql);

            // ---------------- INSERT ----------------
            if (preg_match('/^INSERT INTO `?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)\s*VALUES\s*\(([^)]+)\)/i', $s, $m)) {
                $table = $m[1];
                $cols = array_map(static fn(string $c): string => trim($c, " \t`"), explode(',', $m[2]));
                $vals = array_map('trim', explode(',', $m[3]));
                $row = [];
                foreach ($cols as $i => $col) {
                    $tok = $vals[$i] ?? 'NULL';
                    if (str_starts_with($tok, ':')) {
                        $row[$col] = $params[$tok] ?? null;
                    } elseif (strtoupper($tok) === 'NULL') {
                        $row[$col] = null;
                    } elseif (is_numeric($tok)) {
                        $row[$col] = str_contains($tok, '.') ? (float) $tok : (int) $tok;
                    } else {
                        $row[$col] = trim($tok, "'\"");
                    }
                }
                if (in_array($table, ['contract_asset_links', 'custom_group_members', 'category_service_centers', 'irm_position_entitlements', 'role_permissions'], true)) {
                    $this->tables[$table][] = $row;
                    return [];
                }
                $this->lastId = $this->seedRow($table, $row);
                return [];
            }

            // ---------------- UPDATE ----------------
            if (preg_match('/^UPDATE `?([a-zA-Z0-9_]+)`?\s+SET\s+(.+?)\s+WHERE\s+(.+)$/i', $s, $m)) {
                $table = $m[1];
                $setPart = $m[2];
                $wherePart = $m[3];

                $updates = [];
                foreach (explode(',', $setPart) as $assign) {
                    if (preg_match('/`?([a-zA-Z0-9_]+)`?\s*=\s*(.+)$/', trim($assign), $am)) {
                        $col = $am[1];
                        $tok = trim($am[2]);
                        if (str_starts_with($tok, ':')) {
                            $updates[$col] = $params[$tok] ?? null;
                        } elseif (strtoupper($tok) === 'NULL') {
                            $updates[$col] = null;
                        } elseif (is_numeric($tok)) {
                            $updates[$col] = (int) $tok;
                        } else {
                            $updates[$col] = trim($tok, "'\"");
                        }
                    }
                }

                $rows = $this->tables[$table] ?? [];
                foreach ($rows as $idx => $row) {
                    $match = false;
                    if (preg_match('/`?id`?\s*=\s*:id/i', $wherePart) && isset($params[':id'])) {
                        $match = ((int) ($row['id'] ?? 0) === (int) $params[':id']);
                    } elseif (preg_match('/`?ci_id`?\s*=\s*:cid/i', $wherePart) && isset($params[':cid'])) {
                        $match = ((int) ($row['ci_id'] ?? 0) === (int) $params[':cid']);
                        if (str_contains($wherePart, 'unassigned_at IS NULL')) {
                            $match = $match && ($row['unassigned_at'] ?? null) === null;
                        }
                    }
                    if ($match) {
                        $this->tables[$table][$idx] = array_merge($row, $updates);
                    }
                }
                return [];
            }

            // ---------------- DELETE ----------------
            if (preg_match('/^DELETE FROM `?([a-zA-Z0-9_]+)`?\s+WHERE\s+(.+)$/i', $s, $m)) {
                $table = $m[1];
                $where = $m[2];
                $rows = $this->tables[$table] ?? [];
                $kept = [];
                foreach ($rows as $k => $row) {
                    $drop = false;
                    if (preg_match('/`?([a-zA-Z0-9_]+)`?\s*=\s*(:[a-zA-Z0-9_]+)/', $where, $wm)) {
                        $col = $wm[1];
                        $p = $wm[2];
                        $drop = ((string) ($row[$col] ?? '') === (string) ($params[$p] ?? ''));
                        if (str_contains($where, "group_type = 'custom'")) {
                            $drop = $drop && (($row['group_type'] ?? '') === 'custom');
                        }
                    }
                    if (!$drop) {
                        $kept[$k] = $row;
                    }
                }
                $this->tables[$table] = $kept;
                return [];
            }

            // ---------------- SELECT ----------------
            $t = fn(string $name): array => array_values($this->tables[$name] ?? []);
            $byId = fn(string $name): array => $this->tables[$name] ?? [];

            // 1. data_access_policies
            if (str_contains($s, 'FROM `data_access_policies`') || str_contains($s, 'FROM data_access_policies')) {
                $out = [];
                foreach ($t('data_access_policies') as $p) {
                    if (isset($params[':role_id']) && (int) $p['role_id'] !== (int) $params[':role_id']) {
                        continue;
                    }
                    if (isset($params[':domain']) && ($p['domain'] ?? '') !== $params[':domain']) {
                        continue;
                    }
                    $out[] = $p;
                }
                return $out;
            }

            // 2. role_permissions + permissions
            if (str_contains($s, 'FROM `role_permissions` rp') || str_contains($s, 'FROM role_permissions rp')) {
                $permById = $byId('permissions');
                $out = [];
                $cnt = 0;
                foreach ($t('role_permissions') as $rp) {
                    if (isset($params[':rid']) && (int) $rp['role_id'] !== (int) $params[':rid']) {
                        continue;
                    }
                    if (isset($params[':role_id']) && (int) $rp['role_id'] !== (int) $params[':role_id']) {
                        continue;
                    }
                    $perm = $permById[(int) $rp['permission_id']] ?? null;
                    if ($perm === null) {
                        continue;
                    }
                    if (str_contains($s, 'requires_dual_control = 1')) {
                        if ((int) ($perm['requires_dual_control'] ?? 0) === 1) {
                            $cnt++;
                        }
                        continue;
                    }
                    if (str_contains($s, 'COUNT(*)')) {
                        if (str_contains($s, "'service_center.view_all'") && ($perm['slug'] ?? '') === 'service_center.view_all') {
                            $cnt++;
                        } elseif (str_contains($s, "'irm.admin'") && in_array($perm['slug'] ?? '', ['irm.admin', 'irm.entitlements.manage'], true)) {
                            $cnt++;
                        }
                        continue;
                    }
                    $out[] = ['slug' => $perm['slug'], 'id' => $perm['id']];
                }
                if (str_contains($s, 'COUNT(*)')) {
                    return [['cnt' => $cnt]];
                }
                return $out;
            }

            // 3. roles
            if (preg_match('/FROM `?roles`?\b/i', $s) && !str_contains($s, 'FROM `users`') && !str_contains($s, 'FROM users')) {
                $out = [];
                foreach ($t('roles') as $r) {
                    if (isset($params[':slug']) && strtolower((string) $r['slug']) !== strtolower((string) $params[':slug'])) {
                        continue;
                    }
                    if (isset($params[':id']) && (int) $r['id'] !== (int) $params[':id']) {
                        continue;
                    }
                    $out[] = $r;
                }
                return $out;
            }

            // 4. users
            if (str_contains($s, 'FROM `users`') || str_contains($s, 'FROM users')) {
                $rolesById = $byId('roles');
                $locsById = $byId('locations');
                $out = [];
                foreach ($t('users') as $u) {
                    if (isset($params[':uid']) && (int) $u['id'] !== (int) $params[':uid']) {
                        continue;
                    }
                    if (isset($params[':id']) && (int) $u['id'] !== (int) $params[':id']) {
                        continue;
                    }
                    if (isset($params[':email']) && strtolower((string) ($u['email'] ?? '')) !== strtolower((string) $params[':email'])) {
                        continue;
                    }
                    if (isset($params[':val'])) {
                        $v = strtolower((string) $params[':val']);
                        if ((str_contains($s, 'LOWER(`email`)') || str_contains($s, '`email` = :val')) && strtolower((string) ($u['email'] ?? '')) !== $v) {
                            continue;
                        }
                        if ((str_contains($s, 'LOWER(`username`)') || str_contains($s, '`username` = :val')) && strtolower((string) ($u['username'] ?? '')) !== $v) {
                            continue;
                        }
                    }
                    if (isset($params[':un']) && strtolower((string) ($u['username'] ?? '')) !== strtolower((string) $params[':un'])) {
                        continue;
                    }
                    if (str_contains($s, '`is_anonymized` = 0') && (int) ($u['is_anonymized'] ?? 0) !== 0) {
                        continue;
                    }
                    $role = $rolesById[(int) ($u['role_id'] ?? 0)] ?? ['slug' => 'requester', 'base_role' => 'requester'];
                    $loc = isset($u['location_id']) ? ($locsById[(int) $u['location_id']] ?? null) : null;
                    $out[] = array_merge($u, [
                        'role_slug'     => $role['slug'],
                        'base_role'     => $role['base_role'] ?? $role['slug'],
                        'location_path' => $loc['full_path'] ?? null,
                    ]);
                }
                return $out;
            }

            // 5. locations
            if (str_contains($s, 'FROM `locations`')) {
                $byLocId = $byId('locations');
                $out = [];
                foreach ($t('locations') as $l) {
                    if (isset($params[':id']) && (int) $l['id'] !== (int) $params[':id']) {
                        continue;
                    }
                    if (isset($params[':code']) && strtoupper((string) ($l['code'] ?? '')) !== strtoupper((string) $params[':code'])) {
                        continue;
                    }
                    if (isset($params[':path']) && strtolower((string) ($l['full_path'] ?? '')) !== strtolower((string) $params[':path'])) {
                        continue;
                    }
                    if (isset($params[':val'])) {
                        $v = (string) $params[':val'];
                        if (str_contains($s, 'UPPER(`code`)') && strtoupper((string) ($l['code'] ?? '')) !== strtoupper($v)) {
                            continue;
                        }
                        if (str_contains($s, 'LOWER(`full_path`)') && strtolower((string) ($l['full_path'] ?? '')) !== strtolower($v)) {
                            continue;
                        }
                    }
                    $parent = isset($l['parent_id']) ? ($byLocId[(int) $l['parent_id']] ?? null) : null;
                    $out[] = array_merge($l, [
                        'parent_code' => $parent['code'] ?? null,
                        'parent_path' => $parent['full_path'] ?? null,
                    ]);
                }
                return $out;
            }

            // 6. custom_group_members & custom_groups
            if (str_contains($s, 'FROM `custom_group_members` cgm')) {
                $uById = $byId('users');
                $gById = $byId('custom_groups');
                $out = [];
                foreach ($t('custom_group_members') as $m) {
                    $g = $gById[(int) $m['group_id']] ?? null;
                    $u = $uById[(int) $m['user_id']] ?? null;
                    if ($g === null || $u === null) {
                        continue;
                    }
                    $out[] = [
                        'user_id'  => $u['id'],
                        'group_id' => $g['id'],
                        'slug'     => $g['slug'],
                        'email'    => $u['email'],
                    ];
                }
                return $out;
            }
            if (str_contains($s, 'FROM `custom_groups`')) {
                $out = [];
                foreach ($t('custom_groups') as $g) {
                    if (isset($params[':slug']) && ($g['slug'] ?? '') !== $params[':slug']) {
                        continue;
                    }
                    if (isset($params[':val']) && ($g['slug'] ?? '') !== $params[':val']) {
                        continue;
                    }
                    $out[] = $g;
                }
                return $out;
            }

            // 7. service_center_users, service_center_groups & service_centers
            if (str_contains($s, 'FROM `service_center_users`')) {
                $out = [];
                foreach ($t('service_center_users') as $scu) {
                    if (isset($params[':uid']) && (int) $scu['user_id'] !== (int) $params[':uid']) {
                        continue;
                    }
                    $out[] = ['service_center_id' => $scu['service_center_id']];
                }
                return $out;
            }
            if (str_contains($s, 'FROM `service_center_groups` scg')) {
                $gById = $byId('custom_groups');
                $out = [];
                foreach ($t('service_center_groups') as $scg) {
                    if (($scg['group_type'] ?? '') !== 'custom') {
                        continue;
                    }
                    $g = $gById[(int) ($scg['custom_group_id'] ?? 0)] ?? null;
                    if ($g === null) {
                        continue;
                    }
                    $out[] = ['service_center_id' => $scg['service_center_id'], 'slug' => $g['slug']];
                }
                return $out;
            }
            if (str_contains($s, 'FROM `service_centers`')) {
                $out = [];
                foreach ($t('service_centers') as $sc) {
                    if (isset($params[':slug']) && ($sc['slug'] ?? '') !== $params[':slug']) {
                        continue;
                    }
                    if (isset($params[':val']) && ($sc['slug'] ?? '') !== $params[':val']) {
                        continue;
                    }
                    if (isset($params[':cp']) && strtoupper((string) ($sc['code_prefix'] ?? '')) !== strtoupper((string) $params[':cp'])) {
                        continue;
                    }
                    if (isset($params[':id']) && (int) $sc['id'] !== (int) $params[':id']) {
                        continue;
                    }
                    $out[] = $sc;
                }
                return $out;
            }

            // 8. cmdb_type_templates
            if (str_contains($s, 'FROM `cmdb_type_templates`')) {
                return $t('cmdb_type_templates');
            }

            // 9. configuration_items
            if (str_contains($s, 'FROM `configuration_items`')) {
                $uById = $byId('users');
                $pById = $byId('org_positions');
                $lById = $byId('locations');
                $scById = $byId('service_centers');
                $out = [];
                foreach ($t('configuration_items') as $ci) {
                    if (isset($params[':id']) && (int) $ci['id'] !== (int) $params[':id']) {
                        continue;
                    }
                    if (isset($params[':val'])) {
                        $v = (string) $params[':val'];
                        if (str_contains($s, '`ci_number` = :val') && ($ci['ci_number'] ?? '') !== $v) {
                            continue;
                        }
                        if (str_contains($s, '`asset_tag` = :val') && ($ci['asset_tag'] ?? '') !== $v) {
                            continue;
                        }
                        if (str_contains($s, '`name` = :val') && ($ci['name'] ?? '') !== $v) {
                            continue;
                        }
                    }
                    if (isset($params[':v1']) && ($ci['ci_number'] ?? '') !== $params[':v1'] && ($ci['name'] ?? '') !== ($params[':v2'] ?? '')) {
                        continue;
                    }
                    if (isset($params[':n']) && ($ci['name'] ?? '') !== $params[':n']) {
                        continue;
                    }
                    if (isset($params[':n1']) && ($ci['name'] ?? '') !== $params[':n1'] && ($ci['ci_number'] ?? '') !== ($params[':n2'] ?? '')) {
                        continue;
                    }
                    if (isset($params[':cnum']) && ($ci['ci_number'] ?? '') !== $params[':cnum'] && ($ci['name'] ?? '') !== ($params[':cname'] ?? '')) {
                        continue;
                    }
                    $out[] = array_merge($ci, [
                        'location_path'                   => isset($ci['location_id']) ? ($lById[(int) $ci['location_id']]['full_path'] ?? null) : null,
                        'assigned_user_email'             => isset($ci['assigned_user_id']) ? ($uById[(int) $ci['assigned_user_id']]['email'] ?? null) : null,
                        'business_owner_email'            => isset($ci['business_owner_id']) ? ($uById[(int) $ci['business_owner_id']]['email'] ?? null) : null,
                        'access_manager_email'            => isset($ci['access_manager_id']) ? ($uById[(int) $ci['access_manager_id']]['email'] ?? null) : null,
                        'business_owner_position_code'    => isset($ci['business_owner_position_id']) ? ($pById[(int) $ci['business_owner_position_id']]['code'] ?? null) : null,
                        'technical_owner_position_code'   => isset($ci['technical_owner_position_id']) ? ($pById[(int) $ci['technical_owner_position_id']]['code'] ?? null) : null,
                        'access_manager_position_code'    => isset($ci['access_manager_position_id']) ? ($pById[(int) $ci['access_manager_position_id']]['code'] ?? null) : null,
                        'first_level_service_center_slug' => isset($ci['first_level_service_center_id']) ? ($scById[(int) $ci['first_level_service_center_id']]['slug'] ?? null) : null,
                        'second_level_service_center_slug'=> isset($ci['second_level_service_center_id']) ? ($scById[(int) $ci['second_level_service_center_id']]['slug'] ?? null) : null,
                    ]);
                }
                return $out;
            }

            // 10. ci_relationships
            if (str_contains($s, 'FROM `ci_relationships`')) {
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('ci_relationships') as $rel) {
                    if (isset($params[':p']) && (int) $rel['parent_ci_id'] !== (int) $params[':p']) {
                        continue;
                    }
                    if (isset($params[':c']) && (int) $rel['child_ci_id'] !== (int) $params[':c']) {
                        continue;
                    }
                    if (isset($params[':rt']) && ($rel['relation_type'] ?? '') !== $params[':rt']) {
                        continue;
                    }
                    $pCi = $ciById[(int) $rel['parent_ci_id']] ?? [];
                    $cCi = $ciById[(int) $rel['child_ci_id']] ?? [];
                    $out[] = array_merge($rel, [
                        'parent_ci_number' => $pCi['ci_number'] ?? '',
                        'parent_ci_name'   => $pCi['name'] ?? '',
                        'child_ci_number'  => $cCi['ci_number'] ?? '',
                        'child_ci_name'    => $cCi['name'] ?? '',
                        'parent_ci'        => $pCi['ci_number'] ?? '',
                        'child_ci'         => $cCi['ci_number'] ?? '',
                    ]);
                }
                return $out;
            }

            // 11. contract_asset_links & contracts
            if (str_contains($s, 'FROM `contract_asset_links`')) {
                $cById = $byId('contracts');
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('contract_asset_links') as $cal) {
                    $ciItemId = (int) ($cal['ci_item_id'] ?? $cal['ci_id'] ?? 0);
                    $out[] = [
                        'contract_id'     => $cal['contract_id'],
                        'ci_item_id'      => $ciItemId,
                        'contract_number' => $cById[(int) $cal['contract_id']]['contract_number'] ?? '',
                        'ci_number'       => $ciById[$ciItemId]['ci_number'] ?? '',
                    ];
                }
                return $out;
            }
            if (str_contains($s, 'FROM `contracts`')) {
                $uById = $byId('users');
                $out = [];
                foreach ($t('contracts') as $c) {
                    if (isset($params[':num']) && ($c['contract_number'] ?? '') !== $params[':num']) {
                        continue;
                    }
                    if (isset($params[':val']) && ($c['contract_number'] ?? '') !== $params[':val']) {
                        continue;
                    }
                    $respId = (int) ($c['responsible_user_id'] ?? $c['owner_user_id'] ?? 0);
                    $out[] = array_merge($c, [
                        'responsible_user_email' => $respId > 0 ? ($uById[$respId]['email'] ?? null) : null,
                    ]);
                }
                return $out;
            }

            // 12. license_assignments & software_licenses
            if (str_contains($s, 'FROM `license_assignments`')) {
                $uById = $byId('users');
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('license_assignments') as $a) {
                    if (str_contains($s, 'la.user_id IS NOT NULL') && empty($a['user_id'])) {
                        continue;
                    }
                    if (str_contains($s, 'la.ci_item_id IS NOT NULL') && empty($a['ci_item_id'])) {
                        continue;
                    }
                    $ciItemId = (int) ($a['ci_item_id'] ?? 0);
                    $out[] = array_merge($a, [
                        'email'      => isset($a['user_id']) ? ($uById[(int) $a['user_id']]['email'] ?? null) : null,
                        'user_email' => isset($a['user_id']) ? ($uById[(int) $a['user_id']]['email'] ?? null) : null,
                        'ci_number'  => $ciItemId > 0 ? ($ciById[$ciItemId]['ci_number'] ?? null) : null,
                    ]);
                }
                return $out;
            }
            if (str_contains($s, 'FROM `software_licenses`')) {
                $cById = $byId('contracts');
                $out = [];
                foreach ($t('software_licenses') as $l) {
                    if (isset($params[':val']) && ($l['name'] ?? '') !== $params[':val']) {
                        continue;
                    }
                    $out[] = array_merge($l, [
                        'contract_number' => isset($l['contract_id']) ? ($cById[(int) $l['contract_id']]['contract_number'] ?? null) : null,
                    ]);
                }
                return $out;
            }

            // 13. org_positions & user_positions
            if (str_contains($s, 'FROM `org_positions`')) {
                $pById = $byId('org_positions');
                $out = [];
                foreach ($t('org_positions') as $p) {
                    if (isset($params[':code']) && strtoupper((string) ($p['code'] ?? '')) !== strtoupper((string) $params[':code'])) {
                        continue;
                    }
                    if (isset($params[':val']) && ($p['code'] ?? '') !== $params[':val']) {
                        continue;
                    }
                    $sup = isset($p['supervisor_position_id']) ? ($pById[(int) $p['supervisor_position_id']] ?? null) : null;
                    $out[] = array_merge($p, ['supervisor_position_code' => $sup['code'] ?? null]);
                }
                return $out;
            }
            if (str_contains($s, 'FROM `user_positions`')) {
                $uById = $byId('users');
                $pById = $byId('org_positions');
                $out = [];
                foreach ($t('user_positions') as $up) {
                    if (isset($params[':uid']) && (int) $up['user_id'] !== (int) $params[':uid']) {
                        continue;
                    }
                    if (isset($params[':pid']) && (int) $up['position_id'] !== (int) $params[':pid']) {
                        continue;
                    }
                    $out[] = array_merge($up, [
                        'user_email'    => $uById[(int) $up['user_id']]['email'] ?? '',
                        'position_code' => $pById[(int) $up['position_id']]['code'] ?? '',
                    ]);
                }
                return $out;
            }

            // 14. irm_entitlements, irm_position_entitlements, irm_user_entitlements
            if (str_contains($s, 'FROM `irm_entitlements`')) {
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('irm_entitlements') as $e) {
                    if (isset($params[':id']) && (int) $e['id'] !== (int) $params[':id']) {
                        continue;
                    }
                    if (isset($params[':cid']) && (int) $e['ci_id'] !== (int) $params[':cid']) {
                        continue;
                    }
                    if (isset($params[':ident']) && ($e['identifier'] ?? '') !== $params[':ident']) {
                        continue;
                    }
                    if (isset($params[':val']) && ($e['identifier'] ?? '') !== $params[':val']) {
                        continue;
                    }
                    $out[] = array_merge($e, [
                        'ci_name' => $ciById[(int) $e['ci_id']]['name'] ?? '',
                    ]);
                }
                return $out;
            }
            if (str_contains($s, 'FROM `irm_position_entitlements`')) {
                $pById = $byId('org_positions');
                $eById = $byId('irm_entitlements');
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('irm_position_entitlements') as $pe) {
                    if (isset($params[':pid']) && (int) $pe['position_id'] !== (int) $params[':pid']) {
                        continue;
                    }
                    if (isset($params[':eid']) && (int) $pe['entitlement_id'] !== (int) $params[':eid']) {
                        continue;
                    }
                    $e = $eById[(int) $pe['entitlement_id']] ?? ['ci_id' => 0, 'identifier' => ''];
                    $out[] = array_merge($pe, [
                        'position_code'          => $pById[(int) $pe['position_id']]['code'] ?? '',
                        'ci_name'                => $ciById[(int) $e['ci_id']]['name'] ?? '',
                        'entitlement_identifier' => $e['identifier'],
                    ]);
                }
                return $out;
            }
            if (str_contains($s, 'FROM `irm_user_entitlements`')) {
                $uById = $byId('users');
                $eById = $byId('irm_entitlements');
                $ciById = $byId('configuration_items');
                $pById = $byId('org_positions');
                $out = [];
                foreach ($t('irm_user_entitlements') as $ue) {
                    if (isset($params[':uid']) && (int) $ue['user_id'] !== (int) $params[':uid']) {
                        continue;
                    }
                    if (isset($params[':eid']) && (int) $ue['entitlement_id'] !== (int) $params[':eid']) {
                        continue;
                    }
                    $e = $eById[(int) $ue['entitlement_id']] ?? ['ci_id' => 0, 'identifier' => ''];
                    $out[] = array_merge($ue, [
                        'user_email'             => $uById[(int) $ue['user_id']]['email'] ?? '',
                        'ci_name'                => $ciById[(int) $e['ci_id']]['name'] ?? '',
                        'entitlement_identifier' => $e['identifier'],
                        'source_position_code'   => $pById[(int) ($ue['source_position_id'] ?? 0)]['code'] ?? null,
                    ]);
                }
                return $out;
            }

            // 15. kb_articles
            if (str_contains($s, 'FROM `kb_articles`')) {
                $uById = $byId('users');
                $out = [];
                foreach ($t('kb_articles') as $k) {
                    if (isset($params[':val']) && ($k['slug'] ?? '') !== $params[':val']) {
                        continue;
                    }
                    $out[] = array_merge($k, ['author_email' => $uById[(int) $k['author_id']]['email'] ?? '']);
                }
                return $out;
            }

            // 16. category_service_centers, ticket_categories, canned_responses
            if (str_contains($s, 'FROM `category_service_centers` csc')) {
                $scById = $byId('service_centers');
                $out = [];
                foreach ($t('category_service_centers') as $csc) {
                    $sc = $scById[(int) $csc['service_center_id']] ?? null;
                    if ($sc === null) {
                        continue;
                    }
                    $out[] = [
                        'category_id'     => $csc['category_id'],
                        'sc_id'           => $sc['id'],
                        'slug'            => $sc['slug'],
                        'is_confidential' => $sc['is_confidential'],
                    ];
                }
                return $out;
            }
            if (str_contains($s, 'FROM `ticket_categories`')) {
                $out = [];
                foreach ($t('ticket_categories') as $c) {
                    if (isset($params[':val']) && ($c['slug'] ?? '') !== $params[':val']) {
                        continue;
                    }
                    $out[] = $c;
                }
                return $out;
            }
            if (str_contains($s, 'FROM `canned_responses`')) {
                $scById = $byId('service_centers');
                $out = [];
                foreach ($t('canned_responses') as $cr) {
                    if (isset($params[':id']) && (int) $cr['id'] !== (int) $params[':id']) {
                        continue;
                    }
                    if (isset($params[':val'])) {
                        if (str_contains($s, '`title` = :val') && ($cr['title'] ?? '') !== $params[':val']) {
                            continue;
                        }
                        if (str_contains($s, '`shortcut` = :val') && ($cr['shortcut'] ?? '') !== $params[':val']) {
                            continue;
                        }
                    }
                    $sc = isset($cr['service_center_id']) ? ($scById[(int) $cr['service_center_id']] ?? null) : null;
                    $out[] = array_merge($cr, [
                        'service_center_slug' => $sc['slug'] ?? null,
                        '_sc_id'              => $sc['id'] ?? null,
                        '_sc_conf'            => $sc['is_confidential'] ?? 0,
                        'is_confidential'     => $sc['is_confidential'] ?? 0,
                    ]);
                }
                return $out;
            }

            return [];
        }
    }
}

/**
 * Unit-, Integrations- und Sicherheitstests für F-136:
 * Fachbereichsübergreifende Datenpakete (Cross-Domain Data Packages & Bundles: ZIP + Multi-Entity-JSON),
 * 16-stufige topologische Abhängigkeitsreihenfolge, transaktionaler Cross-Entity-Dry-Run mit Rollback,
 * atomare/Best-Effort-Ausführung, ZIP-Bomb-/Zip-Slip-Abwehr sowie fail-closed Zielobjekt-Berechtigungen.
 */
final class DataPackagesTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private ClockInterface $clock;
    /** @var list<string> */
    private array $tempDirs = [];

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        if (getenv('APP_KEY') === false && empty($_ENV['APP_KEY'])) {
            $k = str_repeat('b', 64);
            putenv('APP_KEY=' . $k);
            $_ENV['APP_KEY'] = $k;
        }
        require_once dirname(__DIR__, 2) . '/app/Core/View.php';

        $this->now = new DateTimeImmutable('2027-01-02 06:45:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    public function runAll(): void
    {
        try {
            $this->testTopologicalOrderAndCuratedPresets();
            $this->testZipRoundtripCrossDomainDryRunAndAtomicImport();
            $this->testJsonBundleRollbackOnErrorAndSkipErrors();
            $this->testZipSecurityZipSlipTamperAndBombProtection();
            $this->testFailClosedPoliciesRevisorAndConfidentialIsolation();
            $this->testSameSystemExportUpsertIdempotencyWithoutAssetTagOrShortcut();
            $this->testSamplePackagesAndViewLayoutInvariants();
        } finally {
            foreach ($this->tempDirs as $dir) {
                $this->removeDirRecursive($dir);
            }
        }

        echo "✅ [OK] DataPackagesTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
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
        $dir = sys_get_temp_dir() . '/sa_f136_' . bin2hex(random_bytes(5));
        mkdir($dir, 0750, true);
        $this->tempDirs[] = $dir;
        return $dir;
    }

    private function removeDirRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDirRecursive($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function buildPackageService(F136TransactionalPdo $pdo, ?string $storageDir = null): DataPackageService
    {
        $audit = new AuditLogRepository($pdo, $this->clock);
        $registry = new ImportExportRegistry([
            new CmdbImportExportHandler($pdo, $audit, $this->clock),
            new LocationImportExportHandler($pdo, $audit, $this->clock),
            new IrmImportExportHandler($pdo, $audit, $this->clock),
            new ContractImportExportHandler($pdo, $audit, $this->clock),
            new UserImportExportHandler($pdo, $audit, $this->clock),
            new KnowledgeImportExportHandler($pdo, $audit, $this->clock),
            new ServiceDeskImportExportHandler($pdo, $audit, $this->clock),
        ]);
        $moduleService = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $pdo) { parent::__construct(pdo: $pdo); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $policyService = new DataAccessPolicyService(
            $pdo,
            new DataAccessPolicyRepository($pdo),
            new RoleRepository($pdo),
            $registry,
            $audit,
            $moduleService,
            $this->clock,
        );

        return new DataPackageService(
            $pdo,
            $registry,
            $policyService,
            new ImportJobRepository($pdo),
            $audit,
            $this->clock,
            new DataPackageArchiveCodec(),
            $storageDir ?? $this->makeTempDir(),
        );
    }

    private function seedBaseRbac(F136TransactionalPdo $pdo): void
    {
        $now = $this->now->format('Y-m-d H:i:s');
        $pdo->seedRow('roles', ['id' => 1, 'slug' => 'admin', 'name' => 'Administrator', 'base_role' => 'admin', 'is_system' => 1]);
        $pdo->seedRow('roles', ['id' => 2, 'slug' => 'agent', 'name' => 'Agent', 'base_role' => 'agent', 'is_system' => 1]);
        $pdo->seedRow('roles', ['id' => 3, 'slug' => 'revisor', 'name' => 'Revisor', 'base_role' => 'revisor', 'is_system' => 1]);
        $pdo->seedRow('roles', ['id' => 4, 'slug' => 'requester', 'name' => 'Melder', 'base_role' => 'requester', 'is_system' => 1]);

        $permId = 1;
        foreach ([
            'data.cmdb.import', 'data.cmdb.export',
            'data.locations.import', 'data.locations.export',
            'data.irm.import', 'data.irm.export',
            'data.contracts.import', 'data.contracts.export',
            'data.users.import', 'data.users.export',
            'data.knowledge.import', 'data.knowledge.export',
            'data.service_desk.import', 'data.service_desk.export',
            'data.templates.manage',
        ] as $slug) {
            $isDual = in_array($slug, ['data.users.import'], true) ? 1 : 0;
            $pdo->seedRow('permissions', ['id' => $permId, 'slug' => $slug, 'requires_dual_control' => $isDual]);
            // Agent gets cmdb + contracts + service_desk export/import
            if (in_array($slug, ['data.cmdb.import', 'data.cmdb.export', 'data.contracts.import', 'data.contracts.export', 'data.service_desk.export'], true)) {
                $pdo->seedJoinRow('role_permissions', ['role_id' => 2, 'permission_id' => $permId]);
            }
            // Revisor gets cmdb + contracts export
            if (in_array($slug, ['data.cmdb.export', 'data.contracts.export'], true)) {
                $pdo->seedJoinRow('role_permissions', ['role_id' => 3, 'permission_id' => $permId]);
            }
            $permId++;
        }

        $pdo->seedRow('users', [
            'id' => 1, 'username' => 'admin', 'email' => 'admin@serviceanker.local', 'first_name' => 'System', 'last_name' => 'Admin',
            'full_name' => 'System Admin', 'role_id' => 1, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'local',
            'password_hash' => '$2y$10$SECRET_HASH_NEVER_EXPORT', 'totp_secret_encrypted' => 'ENC_TOTP_NEVER_EXPORT',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $pdo->seedRow('users', [
            'id' => 2, 'username' => 'agent1', 'email' => 'agent@serviceanker.local', 'first_name' => 'Anna', 'last_name' => 'Agent',
            'full_name' => 'Anna Agent', 'role_id' => 2, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'local',
            'password_hash' => '$2y$10$AGENT_HASH', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $pdo->seedRow('users', [
            'id' => 3, 'username' => 'revisor1', 'email' => 'revisor@serviceanker.local', 'first_name' => 'Rolf', 'last_name' => 'Revisor',
            'full_name' => 'Rolf Revisor', 'role_id' => 3, 'is_active' => 1, 'is_anonymized' => 0, 'auth_source' => 'local',
            'password_hash' => '$2y$10$REV_HASH', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    // =========================================================================
    // 1. TOPOLOGISCHE REIHENFOLGE & PRESETS
    // =========================================================================

    private function testTopologicalOrderAndCuratedPresets(): void
    {
        $pdo = new F136TransactionalPdo();
        $this->seedBaseRbac($pdo);
        $svc = $this->buildPackageService($pdo);

        $this->assertSame(16, count(DataPackageService::TOPOLOGICAL_ORDER), 'TOPOLOGICAL_ORDER deckt alle 16 Zielobjekte ab');
        $this->assertSame(5, count(DataPackageService::PRESET_DEFINITIONS), '5 kuratierte 1-Klick-Presets definiert');

        $unsorted = [
            'knowledge:kb_article',
            'contracts:software_license',
            'irm:position_entitlement',
            'cmdb:ci_relationship',
            'cmdb:configuration_item',
            'locations:location',
            'users:user',
            'contracts:contract',
            'locations:location', // Duplikat
            'invalid:unknown',
        ];
        $sorted = $svc->sortTargetKeysTopologically($unsorted);
        $this->assertSame([
            'locations:location',
            'users:user',
            'cmdb:configuration_item',
            'cmdb:ci_relationship',
            'contracts:contract',
            'contracts:software_license',
            'irm:position_entitlement',
            'knowledge:kb_article',
        ], $sorted, 'sortTargetKeysTopologically ordnet streng Eltern-vor-Kind und entfernt Duplikate/Ungültige');
    }

    // =========================================================================
    // 2. VOLLSTÄNDIGER ZIP-ROUNDTRIP: EXPORT -> CROSS-ENTITY-DRY-RUN -> ATOMARER IMPORT
    // =========================================================================

    private function testZipRoundtripCrossDomainDryRunAndAtomicImport(): void
    {
        $now = $this->now->format('Y-m-d H:i:s');
        $srcPdo = new F136TransactionalPdo();
        $this->seedBaseRbac($srcPdo);

        // Quelle mit zusammenhängenden Datensätzen über 7 Fachbereiche befüllen
        $srcPdo->seedRow('locations', ['id' => 10, 'code' => 'HQ', 'name' => 'Zentrale', 'type' => 'site', 'parent_id' => null, 'full_path' => 'Zentrale', 'sort_order' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $srcPdo->seedRow('locations', ['id' => 11, 'code' => 'HQ-RZ', 'name' => 'Rechenzentrum', 'type' => 'building', 'parent_id' => 10, 'full_path' => 'Zentrale / Rechenzentrum', 'sort_order' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $srcPdo->seedRow('users', [
            'id' => 10, 'username' => 'm.muster', 'email' => 'max@firma.example', 'first_name' => 'Max', 'last_name' => 'Muster',
            'full_name' => 'Max Muster', 'role_id' => 4, 'department' => 'IT', 'location_id' => 11, 'is_active' => 1, 'is_anonymized' => 0,
            'auth_source' => 'local', 'password_hash' => '$2y$10$MUST_NOT_LEAK', 'totp_secret_encrypted' => 'SUPER_SECRET_TOTP',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $srcPdo->seedRow('custom_groups', ['id' => 10, 'slug' => 'ops-team', 'name' => 'Operations Team', 'description' => '=CMD|calc', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $srcPdo->seedJoinRow('custom_group_members', ['group_id' => 10, 'user_id' => 10]);

        $srcPdo->seedRow('service_centers', ['id' => 10, 'slug' => 'it-ops', 'code_prefix' => 'ITO', 'name' => 'IT Operations', 'description' => 'Kernbetrieb', 'support_level' => 'second_level', 'is_confidential' => 0, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $srcPdo->seedJoinRow('service_center_groups', ['id' => 1, 'service_center_id' => 10, 'group_type' => 'custom', 'custom_group_id' => 10]);

        $srcPdo->seedRow('org_positions', ['id' => 10, 'code' => 'POS-CIO', 'name' => 'IT-Leitung', 'department' => 'IT', 'supervisor_position_id' => null, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $srcPdo->seedRow('org_positions', ['id' => 11, 'code' => 'POS-SYS', 'name' => 'Systemadministration', 'department' => 'IT', 'supervisor_position_id' => 10, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $srcPdo->seedRow('configuration_items', [
            'id' => 10, 'ci_number' => 'CI-SRV-001', 'asset_tag' => 'INV-SRV-001', 'name' => 'ERP-Host-01', 'type' => 'server', 'status' => 'operational',
            'location_id' => 11, 'assigned_user_id' => 10, 'business_owner_position_id' => 10, 'technical_owner_position_id' => 11,
            'first_level_service_center_id' => 10, 'incident_selectable' => 1, 'access_control_status' => 'yes',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $srcPdo->seedRow('configuration_items', [
            'id' => 11, 'ci_number' => 'CI-APP-001', 'asset_tag' => 'INV-APP-001', 'name' => 'ERP-App', 'type' => 'software', 'status' => 'operational',
            'location_id' => 11, 'business_owner_position_id' => 10, 'incident_selectable' => 1, 'access_control_status' => 'yes',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $srcPdo->seedRow('ci_relationships', ['id' => 10, 'parent_ci_id' => 10, 'child_ci_id' => 11, 'relation_type' => 'runs_on', 'created_at' => $now]);

        $srcPdo->seedRow('contracts', [
            'id' => 10, 'contract_number' => 'VTR-2027-01', 'title' => 'ERP Wartungsvertrag', 'contract_type' => 'maintenance',
            'vendor_name' => 'ERP GmbH', 'status' => 'active', 'has_costs' => 1, 'cost_amount' => 12000.0, 'cost_interval' => 'yearly',
            'start_date' => '2027-01-01', 'responsible_user_id' => 10, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $srcPdo->seedJoinRow('contract_asset_links', ['contract_id' => 10, 'ci_item_id' => 10]);

        $srcPdo->seedRow('software_licenses', [
            'id' => 10, 'name' => 'ERP Enterprise Seats', 'publisher' => 'ERP GmbH', 'license_model' => 'named_user',
            'total_quantity' => 50, 'contract_id' => 10, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $srcPdo->seedRow('license_assignments', ['id' => 10, 'license_id' => 10, 'user_id' => 10, 'ci_item_id' => null, 'assigned_at' => $now]);
        $srcPdo->seedRow('license_assignments', ['id' => 11, 'license_id' => 10, 'user_id' => null, 'ci_item_id' => 11, 'assigned_at' => $now]);

        $srcPdo->seedRow('irm_entitlements', [
            'id' => 10, 'ci_id' => 11, 'identifier' => 'ERP_ADMIN', 'name' => 'ERP Administration', 'risk_level' => 'high',
            'provisioning_type' => 'manual_ticket', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $srcPdo->seedJoinRow('irm_position_entitlements', ['position_id' => 11, 'entitlement_id' => 10]);

        $srcPdo->seedRow('kb_articles', [
            'id' => 10, 'slug' => 'erp-restart', 'title' => 'ERP Neustart-Anleitung', 'category' => 'Betrieb',
            'keywords' => 'erp,restart', 'content' => 'Schritt 1: Prüfen.', 'solution' => 'Dienst neu starten.',
            'is_public' => 1, 'author_id' => 10, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $srcService = $this->buildPackageService($srcPdo);
        $bundleTargets = [
            'knowledge:kb_article', // absichtlich unsortiert übergeben
            'irm:position_entitlement',
            'irm:irm_entitlement',
            'contracts:software_license',
            'contracts:contract',
            'cmdb:ci_relationship',
            'cmdb:configuration_item',
            'irm:org_position',
            'service_desk:service_center',
            'users:custom_group',
            'users:user',
            'locations:location',
        ];

        $zipDoc = $srcService->exportPackage(new DataPackageExportRequestDto(
            format:     DataPackageFormat::ZIP,
            targetKeys: $bundleTargets,
            presetKey:  'full_system_snapshot',
            userId:     1,
        ));

        $this->assert(str_starts_with($zipDoc->content, "PK\x03\x04"), 'Exportiertes ZIP-Paket besitzt gültige PKZIP-Signatur');
        $this->assertSame('application/zip', $zipDoc->mimeType, 'ZIP MIME-Type korrekt');
        $this->assert(!str_contains($zipDoc->content, 'MUST_NOT_LEAK'), 'Passwort-Hash taucht niemals im ZIP-Paket auf');
        $this->assert(!str_contains($zipDoc->content, 'SUPER_SECRET_TOTP'), 'TOTP-Secret taucht niemals im ZIP-Paket auf');

        // Audit-Log für Export prüfen
        $exportAudits = array_filter($srcPdo->tables['audit_logs'] ?? [], static fn(array $a): bool => ($a['action'] ?? '') === 'data_package_exported');
        $this->assertSame(1, count($exportAudits), 'Export schreibt data_package_exported Audit-Log');

        // ZIP auf Platte ablegen und gegen eine LEERE Ziel-Datenbank (nur Admin/Rollen) per Dry-Run & Execute importieren!
        // Wichtig: In der Quell-DB existieren 3 Systemkonten (admin/agent1/revisor1); im Ziel existieren diese bereits (UPSERT überspringt/aktualisiert sie)
        // und m.muster (role=requester) sowie ALLE Standorte, Gruppen, Service-Center, Stellen, CIs, Topologie, Verträge, Lizenzen, IRM & KB sind KOMPLETT NEU!
        $tmpDir = $this->makeTempDir();
        $zipPath = $tmpDir . '/roundtrip.zip';
        file_put_contents($zipPath, $zipDoc->content);

        // Prüfe CSV-Formula-Injection-Sanitizing & Zirkularitäts-Entkopplung über Codec-Decode
        $codec = new DataPackageArchiveCodec();
        $decodedZip = $codec->decodeFile($zipPath, DataPackageFormat::ZIP);
        $this->assertSame(12, count($decodedZip['entities']), 'ZIP-Manifest enthält alle 12 Entitäten in topologischer Reihenfolge');
        $this->assertSame('locations', $decodedZip['entities'][0]['domain'], 'Erste Entität im ZIP ist locations');
        $this->assertSame('knowledge', $decodedZip['entities'][11]['domain'], 'Letzte Entität im ZIP ist knowledge');

        $userEntity = $decodedZip['entities'][1];
        $this->assertSame('', (string) ($userEntity['records'][0]['group_slugs'] ?? ''), 'group_slugs auf Benutzer bei gleichzeitigem Gruppen-Export geleert (keine Zirkelabhängigkeit)');

        $groupEntity = $decodedZip['entities'][2];
        $this->assertSame("'=CMD|calc", $groupEntity['records'][0]['description'], 'CSV Formula Injection (=CMD|calc) im ZIP-CSV neutralisiert');
        $this->assertSame('max@firma.example', $groupEntity['records'][0]['member_emails'], 'Gruppen-Mitgliedschaft wird stattdessen über custom_group.member_emails transportiert');

        $ciEntity = $decodedZip['entities'][5];
        $this->assertSame('', (string) ($ciEntity['records'][0]['contract_numbers'] ?? ''), 'contract_numbers auf CI bei gleichzeitigem Vertrags-Export geleert (keine Zirkelabhängigkeit)');

        // Leere Ziel-DB anlegen (nur Rollen + 3 Systemkonten admin/agent1/revisor1; alle Fachobjekte leer!)
        $dstPdo = new F136TransactionalPdo();
        $this->seedBaseRbac($dstPdo);
        $dstService = $this->buildPackageService($dstPdo, $this->makeTempDir());

        // 1. Test: Direkter 12-Entitäten-ZIP-Roundtrip im Cross-Entity-Dry-Run (bestehende admin/revisor-Konten
        //    mit unveränderter Rolle sind zulässig, alle 12 neuen Fachobjekte + Querreferenzen werden aufgelöst
        //    und anschließend per Rollback vollständig zurückgerollt!)
        $previewClean = $dstService->previewPackage($zipPath, 'roundtrip.zip', ImportMode::UPSERT, ImportTransactionMode::ROLLBACK_ON_ERROR, 1);
        $this->assertSame(0, $previewClean->errorCount, 'Cross-Entity-Dry-Run über alle 12 abhängigen Entitäten hat 0 Fehler');
        $this->assertSame(0, $previewClean->unauthorizedEntityCount, 'Alle 12 Entitäten für Admin autorisiert');
        $this->assert($previewClean->canExecute, 'Sauberes Datenpaket ist ausführbar (canExecute=true)');
        // GARANTIERT KEINE DB-ÄNDERUNGEN nach Dry-Run (Rollback!)
        $this->assertSame(0, count($dstPdo->tables['locations'] ?? []), 'Dry-Run rollt Standorte vollständig zurück');
        $this->assertSame(0, count($dstPdo->tables['configuration_items'] ?? []), 'Dry-Run rollt CIs vollständig zurück');
        $this->assertSame(0, count($dstPdo->tables['contracts'] ?? []), 'Dry-Run rollt Verträge vollständig zurück');
        $this->assertSame(0, count($dstPdo->tables['irm_entitlements'] ?? []), 'Dry-Run rollt Entitlements vollständig zurück');
        $this->assertSame(0, count($dstPdo->tables['kb_articles'] ?? []), 'Dry-Run rollt KB-Artikel vollständig zurück');

        // 2. Test: Manipuliertes Paket mit Privilege-Escalation (neuer Benutzer mit role_slug=admin) muss im Dry-Run
        //    strikt durch die 4AP-Blockade gesperrt werden und darf 0 DB-Änderungen hinterlassen
        $escalatedJson = $codec->encodeJson(
            ['app_version' => '1.6.2', 'exported_at' => '2027-01-02T06:45:00Z'],
            [
                [
                    'domain'       => 'locations',
                    'entity_type'  => 'location',
                    'matching_key' => 'code',
                    'columns'      => ['code', 'name', 'type'],
                    'records'      => [['code' => 'ESC-LOC', 'name' => 'Rollback Test', 'type' => 'site']],
                ],
                [
                    'domain'       => 'users',
                    'entity_type'  => 'user',
                    'matching_key' => 'email',
                    'columns'      => ['email', 'username', 'first_name', 'last_name', 'role_slug'],
                    'records'      => [[
                        'email'      => 'evil-admin@firma.example',
                        'username'   => 'evil.admin',
                        'first_name' => 'Evil',
                        'last_name'  => 'Admin',
                        'role_slug'  => 'admin',
                    ]],
                ],
            ]
        );
        $escalatedPath = $tmpDir . '/escalated.json';
        file_put_contents($escalatedPath, $escalatedJson);
        $previewEscalated = $dstService->previewPackage($escalatedPath, 'escalated.json', ImportMode::UPSERT, ImportTransactionMode::ROLLBACK_ON_ERROR, 1);
        $this->assert($previewEscalated->errorCount >= 1, '4AP-/Admin-Rollen-Eskalationssperre schützt auch im Datenpaket-Import');
        $this->assert(!$previewEscalated->canExecute, 'Strikter Modus sperrt Ausführung bei 4AP-Blockade');
        $this->assertSame(0, count($dstPdo->tables['locations'] ?? []), 'Fehlgeschlagener 4AP-Dry-Run rollt auch frühere Entitäten zurück');

        // 3. Test: Atomare Ausführung des geprüften ZIP-Pakets
        $execRes = $dstService->executePackage(new DataPackageExecutionRequestDto(
            stagingToken:    $previewClean->stagingToken,
            mode:            ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
            userId:          1,
        ));
        $this->assertSame(ImportJobStatus::COMPLETED, $execRes->status, 'Atomarer Paket-Import erfolgreich abgeschlossen');
        $this->assertSame(12, $execRes->totalEntities, 'Alle 12 Zielobjekte importiert');
        $this->assertSame(0, $execRes->failedCount, '0 fehlgeschlagene Zeilen im atomaren Paket-Import');
        $this->assertSame(2, count($dstPdo->tables['locations'] ?? []), '2 hierarchische Standorte in Ziel-DB importiert');
        $this->assertSame(1, count($dstPdo->tables['custom_group_members'] ?? []), 'Gruppen-Mitgliedschaft über custom_group.member_emails wiederhergestellt');
        $this->assertSame(2, count($dstPdo->tables['configuration_items'] ?? []), '2 CIs in Ziel-DB importiert');
        $this->assertSame(1, count($dstPdo->tables['ci_relationships'] ?? []), '1 CI-Topologie-Kante in Ziel-DB importiert');
        $this->assertSame(1, count($dstPdo->tables['contracts'] ?? []), '1 Vertrag in Ziel-DB importiert');
        $this->assertSame(1, count($dstPdo->tables['contract_asset_links'] ?? []), 'Vertrag<->CI-Verknüpfung über linked_ci_numbers wiederhergestellt');
        $this->assertSame(1, count($dstPdo->tables['software_licenses'] ?? []), '1 Software-Lizenz in Ziel-DB importiert');
        $this->assertSame(1, count($dstPdo->tables['irm_entitlements'] ?? []), '1 IRM-Entitlement in Ziel-DB importiert');
        $this->assertSame(1, count($dstPdo->tables['irm_position_entitlements'] ?? []), '1 IRM-Soll-Matrix-Zuordnung in Ziel-DB importiert');
        $this->assertSame(1, count($dstPdo->tables['kb_articles'] ?? []), '1 KB-Artikel in Ziel-DB importiert');
        $this->assertSame(12, count($dstPdo->tables['import_jobs'] ?? []), 'Für jede Entität wurde ein revisionssicherer import_jobs-Eintrag erzeugt');

        $pkgAudits = array_filter($dstPdo->tables['audit_logs'] ?? [], static fn(array $a): bool => ($a['action'] ?? '') === 'data_package_imported');
        $this->assertSame(1, count($pkgAudits), 'Audit-Log data_package_imported atomar protokolliert');

        // 4. Test: Replay desselben Staging-Tokens muss strikt scheitern (SA-M18)
        $replayBlocked = false;
        try {
            $dstService->executePackage(new DataPackageExecutionRequestDto(
                stagingToken:    $previewClean->stagingToken,
                mode:            ImportMode::UPSERT,
                transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
                userId:          1,
            ));
        } catch (RuntimeException) {
            $replayBlocked = true;
        }
        $this->assert($replayBlocked, 'Wiederverwendung (Replay) eines verbrauchten Paket-Staging-Tokens wird blockiert');
    }

    // =========================================================================
    // 3. MULTI-ENTITY-JSON: ROLLBACK_ON_ERROR VS. SKIP_ERRORS
    // =========================================================================

    private function testJsonBundleRollbackOnErrorAndSkipErrors(): void
    {
        $pdo = new F136TransactionalPdo();
        $this->seedBaseRbac($pdo);
        $svc = $this->buildPackageService($pdo, $this->makeTempDir());
        $codec = new DataPackageArchiveCodec();

        // JSON-Paket mit gültigem Standort, gültigem CI, aber ungültigem Vertrag (unbekannte CI-Referenz)
        $json = $codec->encodeJson(
            ['app_version' => '1.6.2', 'exported_at' => '2027-01-02T06:45:00Z'],
            [
                [
                    'domain'       => 'locations',
                    'entity_type'  => 'location',
                    'matching_key' => 'full_path',
                    'columns'      => ['code', 'name', 'type', 'full_path', 'is_active'],
                    'records'      => [['code' => 'BER', 'name' => 'Berlin', 'type' => 'site', 'full_path' => 'Berlin', 'is_active' => '1']],
                ],
                [
                    'domain'       => 'contracts',
                    'entity_type'  => 'contract',
                    'matching_key' => 'contract_number',
                    'columns'      => ['contract_number', 'title', 'contract_type', 'linked_ci_numbers'],
                    'records'      => [['contract_number' => 'VTR-BROKEN', 'title' => 'Defekt', 'contract_type' => 'saas', 'linked_ci_numbers' => 'CI-NONEXISTENT']],
                ],
            ]
        );

        $tmpDir = $this->makeTempDir();
        $jsonPath = $tmpDir . '/broken_bundle.json';
        file_put_contents($jsonPath, $json);

        // 1. ROLLBACK_ON_ERROR: Fehler im Vertrag muss auch den vorherigen Standort atomar zurückrollen!
        $prevStrict = $svc->previewPackage($jsonPath, 'broken_bundle.json', ImportMode::UPSERT, ImportTransactionMode::ROLLBACK_ON_ERROR, 1);
        $this->assertSame(1, $prevStrict->errorCount, 'Dry-Run erkennt fehlende CI-Referenz im Vertrag');
        $this->assert(!$prevStrict->canExecute, 'ROLLBACK_ON_ERROR sperrt canExecute bei Fehler');

        $resStrict = $svc->executePackage(new DataPackageExecutionRequestDto(
            stagingToken:    $prevStrict->stagingToken,
            mode:            ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
            userId:          1,
        ));
        $this->assertSame(ImportJobStatus::ROLLED_BACK, $resStrict->status, 'Atomarer Paket-Import rollt bei Fehler in später Entität vollständig zurück');
        $this->assertSame(0, count($pdo->tables['locations'] ?? []), 'Auch früherer valider Standort wurde vollständig zurückgerollt');
        $this->assertSame(0, count($pdo->tables['contracts'] ?? []), 'Kein Vertrag in DB nach Rollback');

        // 2. SKIP_ERRORS: Valider Standort wird importiert, defekter Vertrag wird sauber als Fehler gezählt
        $prevSkip = $svc->previewPackage($jsonPath, 'broken_bundle.json', ImportMode::UPSERT, ImportTransactionMode::SKIP_ERRORS, 1);
        $this->assert($prevSkip->canExecute, 'SKIP_ERRORS erlaubt Ausführung wenn mind. 1 Datensatz valide ist');

        $resSkip = $svc->executePackage(new DataPackageExecutionRequestDto(
            stagingToken:    $prevSkip->stagingToken,
            mode:            ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::SKIP_ERRORS,
            userId:          1,
        ));
        $this->assertSame(ImportJobStatus::COMPLETED, $resSkip->status, 'SKIP_ERRORS schließt mit Teilerfolg ab');
        $this->assertSame(1, $resSkip->insertedCount, '1 valider Standort im SKIP_ERRORS-Modus importiert');
        $this->assertSame(1, $resSkip->failedCount, '1 defekter Vertrag im SKIP_ERRORS-Modus gezählt');
        $this->assertSame(1, count($pdo->tables['locations'] ?? []), 'Standort Berlin dauerhaft gespeichert');
    }

    // =========================================================================
    // 4. ZIP-SICHERHEIT: MAGIC BYTES, ZIP-SLIP, SHA-256-TAMPER & ZIP-BOMB (SA-M18)
    // =========================================================================

    private function testZipSecurityZipSlipTamperAndBombProtection(): void
    {
        $codec = new DataPackageArchiveCodec();
        $tmpDir = $this->makeTempDir();

        // 4.1 Magic-Byte-Fälschung (Klartext mit .zip-Endung)
        $fakeZip = $tmpDir . '/fake.zip';
        file_put_contents($fakeZip, 'NOT A ZIP FILE');
        $magicRejected = false;
        try {
            $codec->detectFormat($fakeZip, 'fake.zip');
        } catch (InvalidArgumentException) {
            $magicRejected = true;
        }
        $this->assert($magicRejected, 'Fake-.zip ohne PKZIP-Magic-Bytes wird vor Staging abgewiesen');

        // 4.2 Zip-Slip (../evil.csv)
        $slipZipPath = $tmpDir . '/slip.zip';
        file_put_contents($slipZipPath, $this->buildRawZip(['../evil.csv' => "a;b\n1;2\n", 'manifest.json' => '{}']));
        $slipRejected = false;
        try {
            $codec->decodeFile($slipZipPath, DataPackageFormat::ZIP);
        } catch (InvalidArgumentException) {
            $slipRejected = true;
        }
        $this->assert($slipRejected, 'Zip-Slip-Pfad (../evil.csv) wird strikt abgewiesen');

        // 4.3 Unerlaubte Dateiendung im ZIP (payload.php)
        $phpZipPath = $tmpDir . '/php.zip';
        file_put_contents($phpZipPath, $this->buildRawZip(['entities/payload.php' => '<?php echo 1;', 'manifest.json' => '{}']));
        $phpRejected = false;
        try {
            $codec->decodeFile($phpZipPath, DataPackageFormat::ZIP);
        } catch (InvalidArgumentException) {
            $phpRejected = true;
        }
        $this->assert($phpRejected, 'Unerlaubter Dateipfad (entities/payload.php) im ZIP wird abgewiesen');

        // 4.4 SHA-256-Manipulation gegen manifest.json
        $tamperManifest = json_encode([
            'schema_version' => '1.0',
            'format'         => DataPackageArchiveCodec::FORMAT_SIGNATURE,
            'entities'       => [[
                'domain'      => 'locations',
                'entity_type' => 'location',
                'file'        => 'entities/01_locations__location.csv',
                'sha256'      => str_repeat('0', 64),
            ]],
        ], JSON_THROW_ON_ERROR);
        $tamperZipPath = $tmpDir . '/tamper.zip';
        file_put_contents($tamperZipPath, $this->buildRawZip([
            'manifest.json'                      => $tamperManifest,
            'entities/01_locations__location.csv' => "name;type\nHQ;site\n",
        ]));
        $tamperRejected = false;
        try {
            $codec->decodeFile($tamperZipPath, DataPackageFormat::ZIP);
        } catch (InvalidArgumentException) {
            $tamperRejected = true;
        }
        $this->assert($tamperRejected, 'Manipulation einer CSV gegen manifest.json SHA-256 wird abgewiesen');

        // 4.5 ZIP-Bomb (> 10 MB entpackt aus wenigen KB komprimierter Nullen)
        if (function_exists('gzdeflate')) {
            $bombPayload = str_repeat('A', DataPackageArchiveCodec::MAX_ENTRY_UNCOMPRESSED_BYTES + 4096);
            $bombZipPath = $tmpDir . '/bomb.zip';
            file_put_contents($bombZipPath, $this->buildRawZip([
                'manifest.json'                      => '{}',
                'entities/01_locations__location.csv' => $bombPayload,
            ]));
            $bombRejected = false;
            try {
                $codec->decodeFile($bombZipPath, DataPackageFormat::ZIP);
            } catch (InvalidArgumentException) {
                $bombRejected = true;
            }
            $this->assert($bombRejected, 'ZIP-Bomb (> 10 MB entpackt) wird ohne RAM-Erschöpfung abgewiesen');
        }

        // 4.6 Statische Sicherheitsprüfung auf getStreamIndex() & escape: ''
        $codecSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/ImportExport/DataPackageArchiveCodec.php');
        $this->assert(str_contains($codecSrc, 'getStreamIndex('), 'DataPackageArchiveCodec nutzt Streaming-Entpackung getStreamIndex()');
        $this->assert(str_contains($codecSrc, "fputcsv(\$fp, CsvSafetyHelper::sanitizeRow("), 'DataPackageArchiveCodec schützt CSV-Zellen über CsvSafetyHelper');
    }

    // =========================================================================
    // 5. FAIL-CLOSED BERECHTIGUNGEN, REVISOR & VERTRAULICHE SERVICE-CENTER
    // =========================================================================

    private function testFailClosedPoliciesRevisorAndConfidentialIsolation(): void
    {
        $now = $this->now->format('Y-m-d H:i:s');
        $pdo = new F136TransactionalPdo();
        $this->seedBaseRbac($pdo);

        // Granulare Zielobjekt-Sperre für Agent (role_id=2): contracts:contract erlaubt, contracts:software_license gesperrt!
        $pdo->seedRow('data_access_policies', [
            'role_id' => 2, 'domain' => 'contracts', 'entity_type' => 'contract',
            'can_import' => 1, 'can_export' => 1, 'can_manage_templates' => 0, 'updated_at' => $now,
        ]);
        $pdo->seedRow('data_access_policies', [
            'role_id' => 2, 'domain' => 'contracts', 'entity_type' => 'software_license',
            'can_import' => 0, 'can_export' => 0, 'can_manage_templates' => 0, 'updated_at' => $now,
        ]);

        // Vertrauliches HR-Service-Center vs. öffentliches IT-Service-Center
        $pdo->seedRow('service_centers', ['id' => 1, 'slug' => 'it', 'code_prefix' => 'IT', 'name' => 'IT Desk', 'is_confidential' => 0, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('service_centers', ['id' => 2, 'slug' => 'hr-secret', 'code_prefix' => 'HR', 'name' => 'Vertrauliches HR', 'is_confidential' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedJoinRow('service_center_users', ['service_center_id' => 1, 'user_id' => 2]);

        $svc = $this->buildPackageService($pdo, $this->makeTempDir());
        $codec = new DataPackageArchiveCodec();

        // 5.1 Agent darf kein Paket exportieren, das das gesperrte Zielobjekt contracts:software_license enthält
        $exportBlocked = false;
        try {
            $svc->exportPackage(new DataPackageExportRequestDto(
                format:     DataPackageFormat::JSON,
                targetKeys: ['contracts:contract', 'contracts:software_license'],
                presetKey:  null,
                userId:     2,
            ));
        } catch (AuthorizationException) {
            $exportBlocked = true;
        }
        $this->assert($exportBlocked, 'Granulare Zielobjekt-Sperre blockiert Paket-Export von contracts:software_license für Agent');

        // 5.2 Agent-Export von service_desk:service_center isoliert vertrauliches HR-SC fail-closed!
        $agentScDoc = $svc->exportPackage(new DataPackageExportRequestDto(
            format:     DataPackageFormat::JSON,
            targetKeys: ['service_desk:service_center'],
            presetKey:  null,
            userId:     2,
        ));
        $this->assert(!str_contains($agentScDoc->content, 'hr-secret'), 'Paket-Export isoliert vertrauliches HR-Service-Center für Nicht-Mitglied');
        $this->assert(str_contains($agentScDoc->content, '"slug": "it"'), 'Paket-Export enthält reguläres IT-Service-Center für Agent');

        // 5.3 Paket-Import mit einem gesperrten Zielobjekt -> Dry-Run markiert unauthorized & Execute wirft AuthorizationException
        $pkgJson = $codec->encodeJson(
            ['app_version' => '1.6.2', 'exported_at' => '2027-01-02T06:45:00Z'],
            [
                [
                    'domain'       => 'contracts',
                    'entity_type'  => 'contract',
                    'matching_key' => 'contract_number',
                    'columns'      => ['contract_number', 'title', 'contract_type'],
                    'records'      => [['contract_number' => 'VTR-1', 'title' => 'OK', 'contract_type' => 'saas']],
                ],
                [
                    'domain'       => 'contracts',
                    'entity_type'  => 'software_license',
                    'matching_key' => 'name',
                    'columns'      => ['name', 'total_quantity'],
                    'records'      => [['name' => 'Blocked Lic', 'total_quantity' => '10']],
                ],
            ]
        );
        $tmpDir = $this->makeTempDir();
        $pkgPath = $tmpDir . '/partial_auth.json';
        file_put_contents($pkgPath, $pkgJson);

        $agentPreview = $svc->previewPackage($pkgPath, 'partial_auth.json', ImportMode::UPSERT, ImportTransactionMode::ROLLBACK_ON_ERROR, 2);
        $this->assertSame(1, $agentPreview->unauthorizedEntityCount, 'Dry-Run markiert 1 nicht autorisiertes Zielobjekt im Paket');
        $this->assert(!$agentPreview->canExecute, 'Dry-Run sperrt canExecute bei nicht autorisiertem Zielobjekt');

        $execForbidden = false;
        try {
            $svc->executePackage(new DataPackageExecutionRequestDto(
                stagingToken:    $agentPreview->stagingToken,
                mode:            ImportMode::UPSERT,
                transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
                userId:          2,
            ));
        } catch (AuthorizationException) {
            $execForbidden = true;
        }
        $this->assert($execForbidden, 'executePackage bricht fail-closed mit AuthorizationException ab, wenn ein Zielobjekt gesperrt ist');
        $this->assertSame(0, count($pdo->tables['contracts'] ?? []), 'Keine Teil-Importe nach Fail-Closed-Rechteabbruch');

        // 5.4 Revisor darf freigegebenes Paket exportieren, aber NIEMALS importieren!
        $revisorExport = $svc->exportPackage(new DataPackageExportRequestDto(
            format:     DataPackageFormat::JSON,
            targetKeys: ['cmdb:configuration_item', 'contracts:contract'],
            presetKey:  null,
            userId:     3,
        ));
        $this->assert($revisorExport->sizeBytes > 20, 'Revisor darf freigegebene Zielobjekte als Datenpaket exportieren');

        $revisorPreview = $svc->previewPackage($pkgPath, 'partial_auth.json', ImportMode::UPSERT, ImportTransactionMode::ROLLBACK_ON_ERROR, 3);
        $this->assertSame(2, $revisorPreview->unauthorizedEntityCount, 'Revisor erhält für alle Import-Entitäten im Paket Fail-Closed-Sperre');
        $this->assert(!$revisorPreview->canExecute, 'Revisor darf Pakete niemals ausführen');
    }

    // =========================================================================
    // 6. SAME-SYSTEM EXPORT -> UPSERT IDEMPOTENZ (OHNE ASSET_TAG / SHORTCUT)
    // =========================================================================

    private function testSameSystemExportUpsertIdempotencyWithoutAssetTagOrShortcut(): void
    {
        $now = $this->now->format('Y-m-d H:i:s');
        $pdo = new F136TransactionalPdo();
        $this->seedBaseRbac($pdo);

        // CIs mit und ohne asset_tag (z. B. Cloud/Directory/Software ohne Inventarnummer)
        $pdo->seedRow('configuration_items', [
            'id' => 20, 'ci_number' => 'CI-DIR-AD', 'asset_tag' => null, 'name' => 'Active Directory', 'type' => 'server',
            'status' => 'operational', 'access_control_status' => 'yes', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $pdo->seedRow('configuration_items', [
            'id' => 21, 'ci_number' => 'CI-CLD-001', 'asset_tag' => null, 'name' => 'Microsoft 365', 'type' => 'cloud_service',
            'status' => 'operational', 'access_control_status' => 'yes', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $pdo->seedRow('configuration_items', [
            'id' => 22, 'ci_number' => 'CI-SRV-270001', 'asset_tag' => 'INV-SRV-270001', 'name' => 'App-Server-01', 'type' => 'server',
            'status' => 'operational', 'access_control_status' => 'no', 'created_at' => $now, 'updated_at' => $now,
        ]);
        // Textbaustein ohne Kürzel (shortcut = null)
        $pdo->seedRow('canned_responses', [
            'id' => 30, 'service_center_id' => null, 'category' => 'Allgemein', 'title' => 'Standard-Abschlussmeldung',
            'shortcut' => null, 'content' => 'Dein Ticket wurde erledigt.', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $svc = $this->buildPackageService($pdo, $this->makeTempDir());
        $codec = new DataPackageArchiveCodec();
        $tmpDir = $this->makeTempDir();

        // 1. Export als ZIP -> Default-Matching-Key für CMDB-CIs muss ci_number sein
        $zipDoc = $svc->exportPackage(new DataPackageExportRequestDto(
            format:     DataPackageFormat::ZIP,
            targetKeys: ['cmdb:configuration_item', 'service_desk:canned_response'],
            presetKey:  null,
            userId:     1,
        ));
        $zipPath = $tmpDir . '/same_system.zip';
        file_put_contents($zipPath, $zipDoc->content);

        $decoded = $codec->decodeFile($zipPath, DataPackageFormat::ZIP);
        $this->assertSame('ci_number', $decoded['entities'][1]['matching_key'], 'Standard-Matching-Key für cmdb:configuration_item im Paket ist ci_number');

        // 2. Re-Import (UPSERT) gegen DIESELBE DB -> 0 Fehler, 0 Inserts, 4 Updates, keine Duplikate
        $preview = $svc->previewPackage($zipPath, 'same_system.zip', ImportMode::UPSERT, ImportTransactionMode::ROLLBACK_ON_ERROR, 1);
        $this->assertSame(0, $preview->errorCount, 'Same-System Export->Upsert Dry-Run (inkl. CIs ohne asset_tag & Textbaustein ohne shortcut) hat 0 Fehler');
        $this->assertSame(0, $preview->insertCount, 'Same-System Re-Import erzeugt 0 neue Duplikate');
        $this->assertSame(4, $preview->updateCount, 'Alle 3 CIs + 1 Textbaustein ohne Kürzel werden als Update erkannt');
        $this->assert($preview->canExecute, 'Same-System Re-Import ist ausführbar');

        $exec = $svc->executePackage(new DataPackageExecutionRequestDto(
            stagingToken:    $preview->stagingToken,
            mode:            ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
            userId:          1,
        ));
        $this->assertSame(ImportJobStatus::COMPLETED, $exec->status, 'Same-System Re-Import erfolgreich abgeschlossen');
        $this->assertSame(3, count($pdo->tables['configuration_items'] ?? []), 'Anzahl CIs bleibt nach Same-System-Upsert exakt 3 (keine Duplikate)');
        $this->assertSame(1, count($pdo->tables['canned_responses'] ?? []), 'Anzahl Textbausteine bleibt nach Same-System-Upsert exakt 1 (keine Duplikate)');

        // 3. Abwärtskompatibilität: Älteres JSON-Paket mit explizitem matching_key='asset_tag' und leerem asset_tag nutzt ci_number-Fallback!
        $legacyJson = $codec->encodeJson(
            ['app_version' => '1.6.2', 'exported_at' => '2027-01-02T07:20:00Z'],
            [[
                'domain'       => 'cmdb',
                'entity_type'  => 'configuration_item',
                'matching_key' => 'asset_tag',
                'columns'      => ['ci_number', 'asset_tag', 'name', 'type', 'status'],
                'records'      => [
                    ['ci_number' => 'CI-DIR-AD', 'asset_tag' => '', 'name' => 'Active Directory Core', 'type' => 'server', 'status' => 'operational'],
                    ['ci_number' => 'CI-CLD-001', 'asset_tag' => '', 'name' => 'Microsoft 365 Cloud', 'type' => 'cloud_service', 'status' => 'operational'],
                ],
            ]]
        );
        $legacyPath = $tmpDir . '/legacy_asset_tag_key.json';
        file_put_contents($legacyPath, $legacyJson);

        $legacyPreview = $svc->previewPackage($legacyPath, 'legacy_asset_tag_key.json', ImportMode::UPSERT, ImportTransactionMode::ROLLBACK_ON_ERROR, 1);
        $this->assertSame(0, $legacyPreview->errorCount, 'Fallback auf ci_number verhindert Duplicate-Entry auch bei matching_key=asset_tag mit leerem asset_tag');
        $this->assertSame(2, $legacyPreview->updateCount, 'Beide CIs ohne asset_tag werden über ci_number-Fallback als Update erkannt');
    }

    // =========================================================================
    // 7. 1-KLICK-MUSTERPAKETE & VIEW-LAYOUT-INVARIANTEN
    // =========================================================================

    private function testSamplePackagesAndViewLayoutInvariants(): void
    {
        $pdo = new F136TransactionalPdo();
        $this->seedBaseRbac($pdo);
        $svc = $this->buildPackageService($pdo, $this->makeTempDir());
        $codec = new DataPackageArchiveCodec();
        $tmpDir = $this->makeTempDir();

        // ZIP- & JSON-Musterpaket für Preset cmdb_assets_complete erzeugen und dekodieren
        $sampleZip = $svc->generateSamplePackage(DataPackageFormat::ZIP, [], 'cmdb_assets_complete', 1);
        $this->assert(str_starts_with($sampleZip->content, "PK\x03\x04"), 'Musterpaket ZIP erzeugt gültiges PKZIP');
        $sampleZipPath = $tmpDir . '/sample.zip';
        file_put_contents($sampleZipPath, $sampleZip->content);
        $decZip = $codec->decodeFile($sampleZipPath, DataPackageFormat::ZIP);
        $this->assertSame(5, count($decZip['entities']), 'Musterpaket cmdb_assets_complete enthält alle 5 Zielobjekte');
        $this->assertSame(true, (bool) ($decZip['meta']['is_sample'] ?? false), 'Manifest markiert Musterpaket mit is_sample=true');

        $sampleJson = $svc->generateSamplePackage(DataPackageFormat::JSON, ['locations:location', 'knowledge:kb_article'], null, 1);
        $sampleJsonPath = $tmpDir . '/sample.json';
        file_put_contents($sampleJsonPath, $sampleJson->content);
        $decJson = $codec->decodeFile($sampleJsonPath, DataPackageFormat::JSON);
        $this->assertSame(2, count($decJson['entities']), 'Custom-JSON-Musterpaket enthält genau 2 gewählte Zielobjekte');

        // View-Layout-Invariante: views/data/packages.php nutzt .page-toolbar oberhalb .card & table_footer.php
        $viewSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/views/data/packages.php');
        $toolbarPos = strpos($viewSrc, 'class="page-toolbar"');
        $tabsPos = strpos($viewSrc, 'partials/tabs.php');
        $cardPos = strpos($viewSrc, 'class="card');
        $this->assert(
            $toolbarPos !== false && $tabsPos !== false && $cardPos !== false && $toolbarPos < $tabsPos && $tabsPos < $cardPos,
            'views/data/packages.php platziert partials/tabs.php konsistent in .page-toolbar oberhalb der .card'
        );
        $this->assert(str_contains($viewSrc, 'table_footer.php'), 'views/data/packages.php bindet table_footer.php gemäß 2-Stufen-Tabellenstandard ein');

        // tabs.php enthält den Reiter /data/packages
        $tabsSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/views/data/partials/tabs.php');
        $this->assert(str_contains($tabsSrc, 'href="/data/packages"'), 'views/data/partials/tabs.php verlinkt /data/packages');
    }

    /**
     * Erzeugt rohes PKZIP-Archiv (auch mit manipulierten Pfaden/Größen) für Sicherheits-Unit-Tests.
     *
     * @param array<string, string> $files
     */
    private function buildRawZip(array $files): string
    {
        $localData = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;

        foreach ($files as $name => $content) {
            $uncompSize = strlen($content);
            $crc = crc32($content);
            $compressed = function_exists('gzdeflate') ? gzdeflate($content, 6) : false;
            $method = $compressed !== false ? 8 : 0;
            $compData = $compressed !== false ? $compressed : $content;
            $compSize = strlen($compData);
            $nameLen = strlen($name);

            $lh = pack('VvvvvvVVVvv', 0x04034B50, 20, 0x0800, $method, 0, 0, $crc, $compSize, $uncompSize, $nameLen, 0);
            $localData .= $lh . $name . $compData;
            $centralDir .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0x0800, $method, 0, 0, $crc, $compSize, $uncompSize, $nameLen, 0, 0, 0, 0, 0, $offset) . $name;
            $offset += strlen($lh) + $nameLen + $compSize;
            $count++;
        }

        return $localData . $centralDir . pack('VvvvvVVv', 0x06054B50, 0, 0, $count, $count, strlen($centralDir), $offset, 0);
    }
}

(new DataPackagesTest())->runAll();
