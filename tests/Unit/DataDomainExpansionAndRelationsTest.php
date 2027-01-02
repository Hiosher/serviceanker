<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\AdHocExportRequestDto;
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Repositories\AuditLogRepository;
use App\Repositories\ImportExportTemplateRepository;
use App\Services\DataSampleGeneratorService;
use App\Services\ExportService;
use App\Services\ImportExport\ActorScopedImportExportHandlerInterface;
use App\Services\ImportExport\CmdbImportExportHandler;
use App\Services\ImportExport\ContractImportExportHandler;
use App\Services\ImportExport\DomainImportExportCapabilitiesInterface;
use App\Services\ImportExport\ImportExportRegistry;
use App\Services\ImportExport\IrmImportExportHandler;
use App\Services\ImportExport\KnowledgeImportExportHandler;
use App\Services\ImportExport\LocationImportExportHandler;
use App\Services\ImportExport\ServiceDeskImportExportHandler;
use App\Services\ImportExport\UserImportExportHandler;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\F135InMemoryPdo')) {
    /**
     * Zero-Dependency In-Memory PDO-Mock (ohne pdo_sqlite) für alle 7 Fachbereiche in F-135.
     */
    final class F135InMemoryPdo extends PDO
    {
        /** @var array<string, array<int, array<string, mixed>>> */
        public array $tables = [];
        /** @var array<string, int> */
        private array $autoInc = [];
        public int $lastId = 0;
        public bool $inTx = false;
        /** @var list<array{sql: string, params: array<string, mixed>}> */
        public array $executed = [];

        public function __construct() {}

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string { return (string) $this->lastId; }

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
            $row = ['id' => $id] + $row;
            $this->tables[$table][$id] = $row;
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

                public function __construct(private F135InMemoryPdo $pdo, private string $sql) {}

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
            $this->executed[] = ['sql' => $sql, 'params' => $params];
            $s = preg_replace('/\s+/', ' ', trim($sql)) ?? trim($sql);

            // ---------------- INSERT ----------------
            if (preg_match('/^INSERT INTO `([^`]+)`\s*\(([^)]+)\)\s*VALUES\s*\(([^)]+)\)/i', $s, $m)) {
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
                    } elseif (preg_match("/^'(.*)'$/", $tok, $sm)) {
                        $row[$col] = $sm[1];
                    } elseif (is_numeric($tok)) {
                        $row[$col] = str_contains($tok, '.') ? (float) $tok : (int) $tok;
                    } else {
                        $row[$col] = $tok;
                    }
                }
                $compositeTables = ['custom_group_members', 'category_service_centers', 'service_center_users', 'role_permissions'];
                if (in_array($table, $compositeTables, true)) {
                    $this->tables[$table][] = $row;
                    return [];
                }
                $this->lastId = $this->seedRow($table, $row);
                return [];
            }

            // ---------------- UPDATE ----------------
            if (preg_match('/^UPDATE `([^`]+)` SET (.+?) WHERE (.+)$/i', $s, $m)) {
                $table = $m[1];
                $setPart = $m[2];
                $wherePart = $m[3];
                if (!isset($this->tables[$table])) {
                    return [];
                }
                foreach ($this->tables[$table] as $idx => $row) {
                    $match = false;
                    if (str_contains($wherePart, '`unassigned_at` IS NULL')) {
                        $match = (int) ($row['ci_id'] ?? 0) === (int) ($params[':ci_id'] ?? -1) && ($row['unassigned_at'] ?? null) === null;
                    } elseif (isset($params[':id'])) {
                        $match = (int) ($row['id'] ?? 0) === (int) $params[':id'];
                    }
                    if (!$match) {
                        continue;
                    }
                    foreach (explode(',', $setPart) as $assign) {
                        if (preg_match('/`([^`]+)`\s*=\s*(:\w+)/', $assign, $am)) {
                            $row[$am[1]] = $params[$am[2]] ?? null;
                        }
                    }
                    $this->tables[$table][$idx] = $row;
                }
                return [];
            }

            // ---------------- DELETE ----------------
            if (preg_match('/^DELETE FROM `([^`]+)` WHERE (.+)$/i', $s, $m)) {
                $table = $m[1];
                $where = $m[2];
                if (!isset($this->tables[$table])) {
                    return [];
                }
                $this->tables[$table] = array_filter($this->tables[$table], static function (array $row) use ($where, $params): bool {
                    if (str_contains($where, "`group_type` = 'custom'") && isset($params[':scid'])) {
                        return !((int) ($row['service_center_id'] ?? 0) === (int) $params[':scid'] && ($row['group_type'] ?? '') === 'custom');
                    }
                    if (str_contains($where, '`user_id` IS NOT NULL') && isset($params[':lid'])) {
                        return !((int) ($row['license_id'] ?? 0) === (int) $params[':lid'] && ($row['user_id'] ?? null) !== null);
                    }
                    if (str_contains($where, '`ci_item_id` IS NOT NULL') && isset($params[':lid'])) {
                        return !((int) ($row['license_id'] ?? 0) === (int) $params[':lid'] && ($row['ci_item_id'] ?? null) !== null);
                    }
                    foreach (['ci_item_id' => ':ci_id', 'contract_id' => ':cid', 'category_id' => ':cid', 'user_id' => ':uid', 'group_id' => ':gid'] as $col => $pKey) {
                        if (str_contains($where, "`{$col}` = {$pKey}") && isset($params[$pKey])) {
                            return (int) ($row[$col] ?? 0) !== (int) $params[$pKey];
                        }
                    }
                    return true;
                });
                return [];
            }

            // ---------------- SELECT QUERIES ----------------
            return $this->dispatchSelect($s, $params);
        }

        /**
         * @param array<string, mixed> $params
         * @return list<array<string, mixed>>
         */
        private function dispatchSelect(string $s, array $params): array
        {
            $t = fn(string $name): array => array_values($this->tables[$name] ?? []);
            $byId = fn(string $name): array => $this->tables[$name] ?? [];

            // 1. cmdb_type_templates
            if (str_contains($s, 'FROM `cmdb_type_templates`')) {
                if (isset($params[':ci_type'])) {
                    return array_values(array_filter($t('cmdb_type_templates'), static fn(array $r): bool => ($r['ci_type'] ?? '') === $params[':ci_type']));
                }
                return $t('cmdb_type_templates');
            }

            // 2. locations
            if (str_contains($s, 'FROM `locations`')) {
                if (isset($params[':id'])) {
                    return isset($this->tables['locations'][(int) $params[':id']]) ? [$this->tables['locations'][(int) $params[':id']]] : [];
                }
                return $t('locations');
            }

            // 3. roles & role_permissions
            if (str_contains($s, 'FROM `role_permissions` rp')) {
                $rid = (int) ($params[':rid'] ?? 0);
                $permsById = $byId('permissions');
                $count = 0;
                foreach ($t('role_permissions') as $rp) {
                    if ((int) $rp['role_id'] !== $rid) {
                        continue;
                    }
                    $p = $permsById[(int) $rp['permission_id']] ?? null;
                    if ($p === null) {
                        continue;
                    }
                    if (str_contains($s, '`requires_dual_control` = 1') && (int) ($p['requires_dual_control'] ?? 0) === 1) {
                        $count++;
                    } elseif (str_contains($s, "'service_center.view_all'") && ($p['slug'] ?? '') === 'service_center.view_all') {
                        $count++;
                    }
                }
                return [['cnt' => $count]];
            }
            if (str_contains($s, 'FROM `roles`') && !str_contains($s, 'FROM `users`')) {
                if (isset($params[':slug'])) {
                    return array_values(array_filter($t('roles'), static fn(array $r): bool => ($r['slug'] ?? '') === $params[':slug']));
                }
                return $t('roles');
            }

            // 4. users
            if (str_contains($s, 'FROM `users` u INNER JOIN `roles` r')) {
                $rolesById = $byId('roles');
                $out = [];
                foreach ($t('users') as $u) {
                    $r = $rolesById[(int) $u['role_id']] ?? ['slug' => 'requester', 'base_role' => 'requester'];
                    if (isset($params[':id']) && (int) $u['id'] !== (int) $params[':id']) continue;
                    if (isset($params[':uid']) && (int) $u['id'] !== (int) $params[':uid']) continue;
                    if (str_contains($s, 'u.is_anonymized = 0') && (int) ($u['is_anonymized'] ?? 0) !== 0) continue;
                    if (isset($params[':role_slug']) && $r['slug'] !== $params[':role_slug']) continue;
                    if (isset($params[':is_active']) && (int) $u['is_active'] !== (int) $params[':is_active']) continue;
                    if (isset($params[':auth_source']) && ($u['auth_source'] ?? '') !== $params[':auth_source']) continue;
                    $row = $u;
                    $row['role_slug'] = $r['slug'];
                    $row['base_role'] = $r['base_role'] ?? $r['slug'];
                    $out[] = $row;
                }
                return $out;
            }
            if (str_contains($s, 'FROM `users`')) {
                foreach ($t('users') as $u) {
                    if (isset($params[':email']) && ($u['email'] ?? '') === $params[':email']) return [$u];
                    if (isset($params[':val']) && (str_contains($s, '`email` = :val') ? ($u['email'] ?? '') === $params[':val'] : ($u['username'] ?? '') === $params[':val'])) return [$u];
                    if (isset($params[':id']) && (int) $u['id'] === (int) $params[':id']) return [$u];
                }
                return [];
            }

            // 5. service_center_users & service_center_groups
            if (str_contains($s, 'FROM `service_center_users`')) {
                $uid = (int) ($params[':uid'] ?? 0);
                return array_values(array_map(
                    static fn(array $r): array => ['service_center_id' => $r['service_center_id']],
                    array_filter($t('service_center_users'), static fn(array $r): bool => (int) $r['user_id'] === $uid)
                ));
            }
            if (str_contains($s, 'FROM `service_center_groups` scg')) {
                $cgById = $byId('custom_groups');
                if (isset($params[':uid'])) {
                    $uid = (int) $params[':uid'];
                    $memberGids = [];
                    foreach ($t('custom_group_members') as $m) {
                        if ((int) $m['user_id'] === $uid) $memberGids[(int) $m['group_id']] = true;
                    }
                    $out = [];
                    foreach ($t('service_center_groups') as $scg) {
                        $gid = (int) ($scg['custom_group_id'] ?? 0);
                        if (($scg['group_type'] ?? '') === 'custom' && isset($memberGids[$gid]) && !empty($cgById[$gid]['is_active'])) {
                            $out[] = ['service_center_id' => $scg['service_center_id']];
                        }
                    }
                    return $out;
                }
                $out = [];
                foreach ($t('service_center_groups') as $scg) {
                    if (($scg['group_type'] ?? '') === 'custom' && isset($cgById[(int) $scg['custom_group_id']])) {
                        $out[] = ['service_center_id' => $scg['service_center_id'], 'slug' => $cgById[(int) $scg['custom_group_id']]['slug']];
                    }
                }
                return $out;
            }

            // 6. custom_group_members joins
            if (str_contains($s, 'FROM `custom_group_members` cgm')) {
                $cgById = $byId('custom_groups');
                $uById = $byId('users');
                $out = [];
                foreach ($t('custom_group_members') as $m) {
                    $g = $cgById[(int) $m['group_id']] ?? null;
                    $u = $uById[(int) $m['user_id']] ?? null;
                    if (str_contains($s, 'cgm.user_id, cg.slug') && $g !== null) {
                        $out[] = ['user_id' => $m['user_id'], 'slug' => $g['slug']];
                    } elseif (str_contains($s, 'cgm.group_id, u.email') && $u !== null && (int) ($u['is_anonymized'] ?? 0) === 0) {
                        $out[] = ['group_id' => $m['group_id'], 'email' => $u['email']];
                    }
                }
                usort($out, static fn(array $a, array $b): int => strcmp((string) ($a['slug'] ?? $a['email'] ?? ''), (string) ($b['slug'] ?? $b['email'] ?? '')));
                return $out;
            }

            // 7. custom_groups
            if (str_contains($s, 'FROM `custom_groups`')) {
                $out = [];
                foreach ($t('custom_groups') as $g) {
                    if (isset($params[':val']) && ($g['slug'] ?? '') !== $params[':val']) continue;
                    if (isset($params[':slug']) && ($g['slug'] ?? '') !== $params[':slug']) continue;
                    if (isset($params[':id']) && (int) $g['id'] !== (int) $params[':id']) continue;
                    if (isset($params[':q1']) && !self::likeMatches(($g['slug'] ?? '') . ' ' . ($g['name'] ?? ''), (string) $params[':q1'])) continue;
                    $out[] = $g;
                }
                return $out;
            }

            // 8. service_centers
            if (str_contains($s, 'FROM `service_centers`')) {
                $out = [];
                foreach ($t('service_centers') as $sc) {
                    if (isset($params[':val']) && ($sc['slug'] ?? '') !== $params[':val']) continue;
                    if (isset($params[':slug']) && isset($params[':name'])) {
                        if (($sc['slug'] ?? '') !== $params[':slug'] && ($sc['name'] ?? '') !== $params[':name']) continue;
                    } elseif (isset($params[':slug']) && ($sc['slug'] ?? '') !== $params[':slug']) {
                        continue;
                    }
                    if (isset($params[':id']) && (int) $sc['id'] !== (int) $params[':id']) continue;
                    if (isset($params[':support_level']) && ($sc['support_level'] ?? '') !== $params[':support_level']) continue;
                    if (isset($params[':is_active']) && (int) $sc['is_active'] !== (int) $params[':is_active']) continue;
                    if (isset($params[':is_confidential']) && (int) $sc['is_confidential'] !== (int) $params[':is_confidential']) continue;
                    $out[] = $sc;
                }
                return $out;
            }

            // 9. contract_asset_links
            if (str_contains($s, 'FROM `contract_asset_links` cal')) {
                $cById = $byId('contracts');
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('contract_asset_links') as $l) {
                    $c = $cById[(int) $l['contract_id']] ?? null;
                    $ci = $ciById[(int) $l['ci_item_id']] ?? null;
                    if ($c === null || $ci === null) continue;
                    $out[] = [
                        'contract_id'     => $l['contract_id'],
                        'ci_item_id'      => $l['ci_item_id'],
                        'contract_number' => $c['contract_number'],
                        'ci_number'       => $ci['ci_number'],
                        'name'            => $ci['name'],
                    ];
                }
                return $out;
            }

            // 10. license_assignments
            if (str_contains($s, 'FROM `license_assignments` la')) {
                $uById = $byId('users');
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('license_assignments') as $la) {
                    if (str_contains($s, 'la.user_id IS NOT NULL') && ($la['user_id'] ?? null) !== null) {
                        $u = $uById[(int) $la['user_id']] ?? null;
                        if ($u !== null) $out[] = ['license_id' => $la['license_id'], 'email' => $u['email']];
                    } elseif (str_contains($s, 'la.ci_item_id IS NOT NULL') && ($la['ci_item_id'] ?? null) !== null) {
                        $ci = $ciById[(int) $la['ci_item_id']] ?? null;
                        if ($ci !== null) $out[] = ['license_id' => $la['license_id'], 'ci_number' => $ci['ci_number'], 'name' => $ci['name']];
                    }
                }
                usort($out, static fn(array $a, array $b): int => strcmp((string) ($a['email'] ?? $a['ci_number'] ?? ''), (string) ($b['email'] ?? $b['ci_number'] ?? '')));
                return $out;
            }

            // 11. contracts
            if (str_contains($s, 'FROM `contracts`')) {
                $uById = $byId('users');
                $out = [];
                foreach ($t('contracts') as $c) {
                    if (isset($params[':num']) && ($c['contract_number'] ?? '') !== $params[':num']) continue;
                    if (isset($params[':val']) && ($c['contract_number'] ?? '') !== $params[':val']) continue;
                    if (isset($params[':id']) && (int) $c['id'] !== (int) $params[':id']) continue;
                    if (isset($params[':has_costs']) && (int) ($c['has_costs'] ?? 1) !== (int) $params[':has_costs']) continue;
                    if (isset($params[':status']) && ($c['status'] ?? '') !== $params[':status']) continue;
                    $row = $c;
                    $row['responsible_user_email'] = $uById[(int) ($c['responsible_user_id'] ?? 0)]['email'] ?? '';
                    $out[] = $row;
                }
                return $out;
            }

            // 12. software_licenses
            if (str_contains($s, 'FROM `software_licenses`')) {
                $cById = $byId('contracts');
                $out = [];
                foreach ($t('software_licenses') as $sl) {
                    if (isset($params[':val']) && ($sl['name'] ?? '') !== $params[':val']) continue;
                    if (isset($params[':id']) && (int) $sl['id'] !== (int) $params[':id']) continue;
                    $row = $sl;
                    $row['contract_number'] = isset($sl['contract_id'], $cById[(int) $sl['contract_id']])
                        ? $cById[(int) $sl['contract_id']]['contract_number']
                        : '';
                    $out[] = $row;
                }
                return $out;
            }

            // 13. ci_relationships
            if (str_contains($s, 'FROM `ci_relationships`')) {
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('ci_relationships') as $r) {
                    if (isset($params[':pid']) && (int) $r['parent_ci_id'] !== (int) $params[':pid']) continue;
                    if (isset($params[':cid']) && (int) $r['child_ci_id'] !== (int) $params[':cid']) continue;
                    if (isset($params[':rtype']) && ($r['relation_type'] ?? '') !== $params[':rtype']) continue;
                    if (isset($params[':relation_type']) && ($r['relation_type'] ?? '') !== $params[':relation_type']) continue;
                    $p = $ciById[(int) $r['parent_ci_id']] ?? ['ci_number' => '', 'name' => ''];
                    $c = $ciById[(int) $r['child_ci_id']] ?? ['ci_number' => '', 'name' => ''];
                    $out[] = array_merge($r, [
                        'parent_ci_number' => $p['ci_number'],
                        'parent_ci_name'   => $p['name'],
                        'child_ci_number'  => $c['ci_number'],
                        'child_ci_name'    => $c['name'],
                    ]);
                }
                return $out;
            }

            // 14. configuration_items
            if (str_contains($s, 'FROM `configuration_items`')) {
                $uById = $byId('users');
                $posById = $byId('org_positions');
                $scById = $byId('service_centers');
                $out = [];
                foreach ($t('configuration_items') as $ci) {
                    if (isset($params[':id']) && (int) $ci['id'] !== (int) $params[':id']) continue;
                    if (isset($params[':val'])) {
                        if (str_contains($s, '`asset_tag` = :val') && ($ci['asset_tag'] ?? '') !== $params[':val']) continue;
                        if (str_contains($s, '`ci_number` = :val') && ($ci['ci_number'] ?? '') !== $params[':val']) continue;
                        if (str_contains($s, '`name` = :val') && ($ci['name'] ?? '') !== $params[':val']) continue;
                    }
                    if (isset($params[':cnum']) && isset($params[':cname'])) {
                        if (($ci['ci_number'] ?? '') !== $params[':cnum'] && ($ci['name'] ?? '') !== $params[':cname']) continue;
                    }
                    if (isset($params[':ci_name']) && isset($params[':ci_num'])) {
                        if (($ci['name'] ?? '') !== $params[':ci_name'] && ($ci['ci_number'] ?? '') !== $params[':ci_num']) continue;
                    }
                    if (isset($params[':security_criticality']) && ($ci['security_criticality'] ?? '') !== $params[':security_criticality']) continue;
                    if (isset($params[':type']) && ($ci['type'] ?? '') !== $params[':type']) continue;
                    $row = $ci;
                    $row['owner_email'] = $uById[(int) ($ci['owner_id'] ?? 0)]['email'] ?? null;
                    $row['assigned_user_email'] = $uById[(int) ($ci['assigned_user_id'] ?? 0)]['email'] ?? null;
                    $row['business_owner_email'] = $uById[(int) ($ci['business_owner_id'] ?? 0)]['email'] ?? null;
                    $row['access_manager_email'] = $uById[(int) ($ci['access_manager_id'] ?? 0)]['email'] ?? null;
                    $row['business_owner_position_code'] = $posById[(int) ($ci['business_owner_position_id'] ?? 0)]['code'] ?? null;
                    $row['technical_owner_position_code'] = $posById[(int) ($ci['technical_owner_position_id'] ?? 0)]['code'] ?? null;
                    $row['access_manager_position_code'] = $posById[(int) ($ci['access_manager_position_id'] ?? 0)]['code'] ?? null;
                    $row['first_level_service_center_slug'] = $scById[(int) ($ci['first_level_service_center_id'] ?? 0)]['slug'] ?? null;
                    $row['second_level_service_center_slug'] = $scById[(int) ($ci['second_level_service_center_id'] ?? 0)]['slug'] ?? null;
                    $out[] = $row;
                }
                return $out;
            }

            // 15. IRM tables
            if (str_contains($s, 'FROM `org_positions`')) {
                $out = [];
                foreach ($t('org_positions') as $p) {
                    if (isset($params[':code']) && ($p['code'] ?? '') !== $params[':code']) continue;
                    if (isset($params[':val']) && ($p['code'] ?? '') !== $params[':val'] && ($p['name'] ?? '') !== $params[':val']) continue;
                    if (isset($params[':id']) && (int) $p['id'] !== (int) $params[':id']) continue;
                    $out[] = $p;
                }
                return $out;
            }
            if (str_contains($s, 'FROM `user_positions`')) {
                $uById = $byId('users');
                $pById = $byId('org_positions');
                $out = [];
                foreach ($t('user_positions') as $up) {
                    if (isset($params[':uid']) && (int) $up['user_id'] !== (int) $params[':uid']) continue;
                    if (isset($params[':pid']) && (int) $up['position_id'] !== (int) $params[':pid']) continue;
                    if (isset($params[':vf']) && ($up['valid_from'] ?? '') !== $params[':vf']) continue;
                    if (isset($params[':is_primary']) && (int) $up['is_primary'] !== (int) $params[':is_primary']) continue;
                    $out[] = array_merge($up, [
                        'user_email'    => $uById[(int) $up['user_id']]['email'] ?? '',
                        'position_code' => $pById[(int) $up['position_id']]['code'] ?? '',
                    ]);
                }
                return $out;
            }
            if (str_contains($s, 'FROM `irm_entitlements`')) {
                $out = [];
                foreach ($t('irm_entitlements') as $e) {
                    if (isset($params[':ci_id']) && (int) $e['ci_id'] !== (int) $params[':ci_id']) continue;
                    if (isset($params[':ident']) && ($e['identifier'] ?? '') !== $params[':ident']) continue;
                    if (isset($params[':id']) && (int) $e['id'] !== (int) $params[':id']) continue;
                    $out[] = $e;
                }
                return $out;
            }
            if (str_contains($s, 'FROM `irm_position_entitlements`')) {
                $pById = $byId('org_positions');
                $eById = $byId('irm_entitlements');
                $ciById = $byId('configuration_items');
                $out = [];
                foreach ($t('irm_position_entitlements') as $pe) {
                    if (isset($params[':pid']) && (int) $pe['position_id'] !== (int) $params[':pid']) continue;
                    if (isset($params[':eid']) && (int) $pe['entitlement_id'] !== (int) $params[':eid']) continue;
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
                    if (isset($params[':uid']) && (int) $ue['user_id'] !== (int) $params[':uid']) continue;
                    if (isset($params[':eid']) && (int) $ue['entitlement_id'] !== (int) $params[':eid']) continue;
                    if (isset($params[':status']) && ($ue['status'] ?? '') !== $params[':status']) continue;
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

            // 16. kb_articles
            if (str_contains($s, 'FROM `kb_articles`')) {
                $uById = $byId('users');
                $out = [];
                foreach ($t('kb_articles') as $k) {
                    if (isset($params[':val'])) {
                        if (str_contains($s, '`slug` = :val') && ($k['slug'] ?? '') !== $params[':val']) continue;
                        if (str_contains($s, '`title` = :val') && ($k['title'] ?? '') !== $params[':val']) continue;
                    }
                    if (isset($params[':is_public']) && (int) $k['is_public'] !== (int) $params[':is_public']) continue;
                    if (isset($params[':cat']) && !self::likeMatches((string) ($k['category'] ?? ''), (string) $params[':cat'])) continue;
                    $out[] = array_merge($k, ['author_email' => $uById[(int) $k['author_id']]['email'] ?? '']);
                }
                return $out;
            }

            // 17. category_service_centers & ticket_categories & canned_responses
            if (str_contains($s, 'FROM `category_service_centers` csc')) {
                $scById = $byId('service_centers');
                $out = [];
                foreach ($t('category_service_centers') as $csc) {
                    $sc = $scById[(int) $csc['service_center_id']] ?? null;
                    if ($sc === null) continue;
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
                    if (isset($params[':val']) && ($c['slug'] ?? '') !== $params[':val']) continue;
                    if (isset($params[':q1']) && !self::likeMatches(($c['slug'] ?? '') . ' ' . ($c['name'] ?? ''), (string) $params[':q1'])) continue;
                    $out[] = $c;
                }
                return $out;
            }
            if (str_contains($s, 'FROM `canned_responses`')) {
                $scById = $byId('service_centers');
                $out = [];
                foreach ($t('canned_responses') as $cr) {
                    if (isset($params[':val']) && ($cr['shortcut'] ?? '') !== $params[':val'] && ($cr['title'] ?? '') !== $params[':val']) continue;
                    if (isset($params[':id']) && (int) $cr['id'] !== (int) $params[':id']) continue;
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

        private static function likeMatches(string $haystack, string $likePattern): bool
        {
            $needle = strtolower(trim(str_replace(['!%', '!_', '!!', '%'], ['%', '_', '!', ''], $likePattern)));
            return $needle === '' || str_contains(strtolower($haystack), $needle);
        }
    }
}

/**
 * Unit- und Integrationstests für F-135:
 * Ausbau & Vertiefung aller 6 Fachbereichs-Gruppen (7 Domänen, 16 Zielobjekte)
 * inkl. bereichsübergreifender Inline-Referenzen, dynamischer CMDB-Custom-Fields (`attr:<key>`),
 * 4-stufiger Standort-Hierarchie, 4AP-/Privilege-Escalation-Blockade und SC-Vertraulichkeitsisolation.
 */
final class DataDomainExpansionAndRelationsTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private ClockInterface $clock;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        if (getenv('APP_KEY') === false && empty($_ENV['APP_KEY'])) {
            $testKey = str_repeat('a', 64);
            putenv('APP_KEY=' . $testKey);
            $_ENV['APP_KEY'] = $testKey;
        }
        require_once dirname(__DIR__, 2) . '/app/Core/View.php';
        $this->now = new DateTimeImmutable('2027-01-02 05:30:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    public function runAll(): void
    {
        $this->testAllSevenDomainsAndFifteenEntitiesRegistered();
        $this->testLocationHierarchyCycleValidationAndTreeExport();
        $this->testCmdbDeepenedFieldsCustomAttrsAndRelationships();
        $this->testIrmFiveEntitiesAndSecurityGuards();
        $this->testContractsAndSoftwareLicensesWithInlineRelations();
        $this->testUsersAndCustomGroupsPrivacyAndFourEyesBlocks();
        $this->testKnowledgeBaseImportAndExport();
        $this->testServiceDeskMasterDataAndConfidentialIsolation();
        $this->testQuickInspectMismatchViewAndCiRelationshipScope();

        echo "✅ [OK] DataDomainExpansionAndRelationsTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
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
            throw new RuntimeException(sprintf(
                'Assertion failed: %s (expected %s, got %s)',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function createSeededPdo(): F135InMemoryPdo
    {
        $pdo = new F135InMemoryPdo();
        $now = $this->now->format('Y-m-d H:i:s');

        $pdo->seedRow('roles', ['id' => 1, 'slug' => 'admin', 'name' => 'Systemadministrator', 'base_role' => 'admin', 'is_system' => 1]);
        $pdo->seedRow('roles', ['id' => 2, 'slug' => 'revisor', 'name' => 'Revisor', 'base_role' => 'revisor', 'is_system' => 1]);
        $pdo->seedRow('roles', ['id' => 3, 'slug' => 'agent', 'name' => 'Bearbeiter', 'base_role' => 'agent', 'is_system' => 1]);
        $pdo->seedRow('roles', ['id' => 4, 'slug' => 'requester', 'name' => 'Melder', 'base_role' => 'requester', 'is_system' => 1]);
        $pdo->seedRow('roles', ['id' => 5, 'slug' => 'custom_admin_like', 'name' => 'Delegierter Admin', 'base_role' => 'admin', 'is_system' => 0]);
        $pdo->seedRow('roles', ['id' => 6, 'slug' => 'dual_control_auditor', 'name' => 'Sonder-Prüfer', 'base_role' => 'agent', 'is_system' => 0]);

        $pdo->seedRow('permissions', ['id' => 1, 'slug' => 'audit.view_ip', 'module' => 'audit', 'requires_dual_control' => 1]);
        $pdo->seedRow('permissions', ['id' => 2, 'slug' => 'service_center.view_all', 'module' => 'audit', 'requires_dual_control' => 0]);
        $pdo->seedRow('permissions', ['id' => 3, 'slug' => 'ticket.work', 'module' => 'ticket', 'requires_dual_control' => 0]);
        $pdo->seedJoinRow('role_permissions', ['role_id' => 6, 'permission_id' => 1]);
        $pdo->seedJoinRow('role_permissions', ['role_id' => 3, 'permission_id' => 3]);

        $pdo->seedRow('users', ['id' => 1, 'role_id' => 1, 'auth_source' => 'local', 'username' => 'admin', 'email' => 'admin@serviceanker.local', 'password_hash' => 'SECRET_HASH_ADMIN', 'first_name' => 'Sys', 'last_name' => 'Admin', 'department' => 'IT', 'totp_secret_encrypted' => 'ENC_TOTP_SECRET', 'totp_recovery_codes_hash' => 'ENC_REC', 'is_active' => 1, 'is_anonymized' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('users', ['id' => 2, 'role_id' => 3, 'auth_source' => 'local', 'username' => 'agent1', 'email' => 'agent@serviceanker.local', 'password_hash' => 'SECRET_HASH_AGENT', 'first_name' => 'Anna', 'last_name' => 'Agent', 'department' => 'IT', 'totp_secret_encrypted' => null, 'is_active' => 1, 'is_anonymized' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('users', ['id' => 3, 'role_id' => 4, 'auth_source' => 'local', 'username' => 'req1', 'email' => 'req@serviceanker.local', 'password_hash' => 'SECRET_HASH_REQ', 'first_name' => 'Rolf', 'last_name' => 'Requester', 'department' => 'Vertrieb', 'totp_secret_encrypted' => null, 'is_active' => 1, 'is_anonymized' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('users', ['id' => 4, 'role_id' => 6, 'auth_source' => 'local', 'username' => 'dcuser', 'email' => 'dc@serviceanker.local', 'password_hash' => 'SECRET_HASH_DC', 'first_name' => 'Dora', 'last_name' => 'DualControl', 'department' => 'Revision', 'totp_secret_encrypted' => null, 'is_active' => 1, 'is_anonymized' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('users', ['id' => 5, 'role_id' => 4, 'auth_source' => 'local', 'username' => 'anon1', 'email' => 'anon@serviceanker.local', 'password_hash' => 'SECRET_HASH_ANON', 'first_name' => 'Anonymisiert', 'last_name' => 'User', 'department' => null, 'totp_secret_encrypted' => null, 'is_active' => 0, 'is_anonymized' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $pdo->seedRow('service_centers', ['id' => 1, 'slug' => 'it', 'code_prefix' => 'IT', 'name' => 'IT-Service', 'support_level' => 'first_level', 'is_confidential' => 0, 'is_active' => 1, 'is_csat_enabled' => 0, 'ai_enabled' => 1, 'allow_requester_co_requesters' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('service_centers', ['id' => 2, 'slug' => 'it-infra', 'code_prefix' => 'INFRA', 'name' => 'IT-Infrastruktur', 'support_level' => 'second_level', 'is_confidential' => 0, 'is_active' => 1, 'is_csat_enabled' => 0, 'ai_enabled' => 1, 'allow_requester_co_requesters' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('service_centers', ['id' => 3, 'slug' => 'hr', 'code_prefix' => 'HR', 'name' => 'Personal (HR)', 'support_level' => 'first_level', 'is_confidential' => 1, 'is_active' => 1, 'is_csat_enabled' => 0, 'ai_enabled' => 1, 'allow_requester_co_requesters' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedJoinRow('service_center_users', ['service_center_id' => 1, 'user_id' => 2, 'is_primary' => 1, 'member_role' => 'agent', 'source' => 'manual', 'assigned_at' => $now]);

        $pdo->seedRow('custom_groups', ['id' => 1, 'slug' => 'workplace', 'name' => 'Workplace Team', 'description' => 'Endgeräte', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('custom_groups', ['id' => 2, 'slug' => 'network', 'name' => 'Netzwerk Team', 'description' => 'LAN/WAN', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('service_center_groups', ['id' => 1, 'service_center_id' => 1, 'group_type' => 'ldap', 'custom_group_id' => null, 'ldap_group_name' => 'SG_IT_LDAP', 'assigned_at' => $now]);

        $pdo->seedRow('org_positions', ['id' => 1, 'name' => 'IT Leitung', 'code' => 'POS-IT-LEAD', 'department' => 'IT', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('org_positions', ['id' => 2, 'name' => 'Applikationsbetrieb', 'code' => 'POS-APP-OPS', 'department' => 'IT', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $pdo->seedRow('cmdb_type_templates', [
            'id'                => 1,
            'ci_type'           => 'server',
            'label'             => 'Server',
            'is_system'         => 1,
            'schema_definition' => json_encode([
                ['name' => 'cpu_cores', 'label' => 'CPU-Kerne', 'type' => 'number', 'required' => false],
                ['name' => 'os_version', 'label' => 'Betriebssystem', 'type' => 'text', 'required' => false],
            ], JSON_THROW_ON_ERROR),
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);

        return $pdo;
    }

    private function buildFullRegistry(F135InMemoryPdo $pdo): ImportExportRegistry
    {
        $audit = new AuditLogRepository($pdo);
        return new ImportExportRegistry([
            new CmdbImportExportHandler($pdo, $audit, $this->clock),
            new LocationImportExportHandler($pdo, $audit, $this->clock),
            new IrmImportExportHandler($pdo, $audit, $this->clock),
            new ContractImportExportHandler($pdo, $audit, $this->clock),
            new UserImportExportHandler($pdo, $audit, $this->clock),
            new KnowledgeImportExportHandler($pdo, $audit, $this->clock),
            new ServiceDeskImportExportHandler($pdo, $audit, $this->clock),
        ]);
    }

    private function testAllSevenDomainsAndFifteenEntitiesRegistered(): void
    {
        $pdo = $this->createSeededPdo();
        $registry = $this->buildFullRegistry($pdo);

        $domains = $registry->getRegisteredDomains();
        $this->assertSame(7, count($domains), 'Alle 7 Fachbereiche in ImportExportRegistry registriert');

        $sampleService = new DataSampleGeneratorService($registry);
        $totalEntities = 0;

        foreach ($domains as $domain) {
            $handler = $registry->getHandler($domain);
            $this->assert($handler instanceof DomainImportExportCapabilitiesInterface, "Handler für {$domain->value} implementiert DomainImportExportCapabilitiesInterface");
            $entities = $handler->getSupportedEntities();
            $this->assert($entities !== [], "Handler für {$domain->value} liefert mindestens ein Zielobjekt");

            foreach (array_keys($entities) as $entityType) {
                $totalEntities++;
                $fields = $handler->getAvailableFields($entityType);
                $this->assert($fields !== [], "Zielfelder vorhanden für {$domain->value}:{$entityType}");

                $csvDoc = $sampleService->generateForEntity($domain, $entityType, ExportFormat::CSV);
                $jsonDoc = $sampleService->generateForEntity($domain, $entityType, ExportFormat::JSON);
                $this->assert(str_starts_with($csvDoc->content, "\xEF\xBB\xBF"), "CSV-Musterdatei mit UTF-8 BOM für {$domain->value}:{$entityType}");
                $decoded = json_decode($jsonDoc->content, true);
                $this->assert(is_array($decoded) && count($decoded) >= 1, "JSON-Musterdatei valide für {$domain->value}:{$entityType}");
            }
        }

        $this->assertSame(16, $totalEntities, 'Insgesamt 16 Zielobjekte über alle 7 Fachbereiche verfügbar');

        // public/index.php registriert alle 7 Handler
        $indexSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/public/index.php');
        foreach ([
            'CmdbImportExportHandler',
            'LocationImportExportHandler',
            'IrmImportExportHandler',
            'ContractImportExportHandler',
            'UserImportExportHandler',
            'KnowledgeImportExportHandler',
            'ServiceDeskImportExportHandler',
        ] as $cls) {
            $this->assert(str_contains($indexSrc, $cls), "public/index.php registriert {$cls}");
        }
    }

    private function testLocationHierarchyCycleValidationAndTreeExport(): void
    {
        $pdo = $this->createSeededPdo();
        $handler = new LocationImportExportHandler($pdo, new AuditLogRepository($pdo), $this->clock);

        $rSite = $handler->validateRow('location', ['code' => 'HQ', 'name' => 'Hauptstandort', 'type' => 'site'], 'full_path', ImportMode::UPSERT);
        $this->assert($rSite->isValid && $rSite->action === 'insert', 'Site valide');
        $handler->executeInsert('location', $rSite->normalizedData, 1);

        $rBld = $handler->validateRow('location', ['code' => 'HQ-A', 'name' => 'Gebäude A', 'type' => 'building', 'parent_code' => 'HQ'], 'full_path', ImportMode::UPSERT);
        $this->assert($rBld->isValid, 'Building unter Site valide');
        $handler->executeInsert('location', $rBld->normalizedData, 1);

        $rFlr = $handler->validateRow('location', ['code' => 'HQ-A-2', 'name' => '2. OG', 'type' => 'floor', 'parent_path' => 'Hauptstandort / Gebäude A'], 'full_path', ImportMode::UPSERT);
        $this->assert($rFlr->isValid, 'Floor über parent_path mit Slash-Trenner valide');
        $handler->executeInsert('location', $rFlr->normalizedData, 1);

        $rRm = $handler->validateRow('location', ['full_path' => 'Hauptstandort > Gebäude A > 2. OG > Raum 204', 'code' => 'HQ-204', 'type' => 'room'], 'full_path', ImportMode::UPSERT);
        $this->assert($rRm->isValid, 'Room implizit über full_path valide');
        $handler->executeInsert('location', $rRm->normalizedData, 1);

        $badBld = $handler->validateRow('location', ['name' => 'Loose Building', 'type' => 'building'], 'full_path', ImportMode::UPSERT);
        $this->assert(!$badBld->isValid, 'Building ohne übergeordnete Site wird abgelehnt');

        $badSite = $handler->validateRow('location', ['name' => 'Nested Site', 'type' => 'site', 'parent_code' => 'HQ'], 'full_path', ImportMode::UPSERT);
        $this->assert(!$badSite->isValid, 'Site mit Elternknoten wird abgelehnt');

        $badCycle = $handler->validateRow('location', ['code' => 'HQ', 'name' => 'Hauptstandort', 'type' => 'site', 'parent_code' => 'HQ-A'], 'code', ImportMode::UPSERT);
        $this->assert(!$badCycle->isValid, 'Zyklische Standort-Hierarchie wird blockiert');

        $dupCode = $handler->validateRow('location', ['code' => 'HQ-A', 'name' => 'Anderes Gebäude', 'type' => 'building', 'parent_code' => 'HQ'], 'full_path', ImportMode::UPSERT);
        $this->assert(!$dupCode->isValid, 'Doppeltes Standort-Kürzel wird abgelehnt');

        $exported = $handler->getExportData('location');
        $this->assertSame(4, count($exported), 'Alle 4 Standorte exportiert');
        $this->assertSame(['site', 'building', 'floor', 'room'], array_column($exported, 'type'), 'Export erfolgt in topologischer Baumreihenfolge');
        $this->assertSame('Hauptstandort › Gebäude A › 2. OG › Raum 204', $exported[3]['full_path'], 'Vollständiger Standortpfad korrekt zusammengesetzt');

        $roomsOnly = $handler->getExportData('location', ['type' => 'room']);
        $this->assertSame(1, count($roomsOnly), 'Export-Filter type=room greift');
    }

    private function testCmdbDeepenedFieldsCustomAttrsAndRelationships(): void
    {
        $pdo = $this->createSeededPdo();
        $audit = new AuditLogRepository($pdo);

        $locHandler = new LocationImportExportHandler($pdo, $audit, $this->clock);
        $locHandler->executeInsert('location', ['parent_id' => null, 'type' => 'site', 'name' => 'RZ Nord', 'code' => 'RZ1', 'sort_order' => 10, 'is_active' => 1], 1);
        $contractHandler = new ContractImportExportHandler($pdo, $audit, $this->clock);
        $contractHandler->executeInsert('contract', [
            'contract_number' => 'VTR-100', 'title' => 'Server Wartung', 'contract_type' => 'maintenance',
            'vendor_name' => 'HPE', 'has_costs' => 1, 'cost_amount' => 5000.0, 'cost_interval' => 'yearly',
            'start_date' => '2026-01-01', 'status' => 'active', 'responsible_user_id' => 1,
        ], 1);

        $cmdb = new CmdbImportExportHandler($pdo, $audit, $this->clock);

        $fields = $cmdb->getAvailableFields('configuration_item');
        $this->assert(isset($fields['attr:cpu_cores']), 'Dynamisches Typ-Vorlagen-Feld attr:cpu_cores im CMDB-Feldschema enthalten');
        $this->assert(isset($fields['location_path']) && isset($fields['contract_numbers']), 'Vertiefte CMDB-Felder location_path & contract_numbers vorhanden');

        $val1 = $cmdb->validateRow('configuration_item', [
            'name'                             => 'db-srv-01',
            'asset_tag'                        => 'INV-DB-01',
            'ci_number'                        => 'CI-DB-001',
            'type'                             => 'server',
            'status'                           => 'operational',
            'serial_number'                    => 'SN-9911',
            'location_path'                    => 'RZ1',
            'owner_email'                      => 'admin@serviceanker.local',
            'assigned_user_email'              => 'agent@serviceanker.local',
            'business_owner_email'             => 'admin@serviceanker.local',
            'business_owner_position_code'     => 'POS-IT-LEAD',
            'technical_owner_position_code'    => 'POS-APP-OPS',
            'access_manager_email'             => 'agent@serviceanker.local',
            'access_manager_position_code'     => 'POS-APP-OPS',
            'access_control_status'            => 'yes',
            'security_criticality'             => 'very_high',
            'network_exposure'                 => 'dmz',
            'first_level_service_center_slug'  => 'it',
            'second_level_service_center_slug' => 'it-infra',
            'incident_selectable'              => '1',
            'contract_numbers'                 => 'VTR-100',
            'attr:cpu_cores'                   => '32',
            'attr:os_version'                  => 'Debian 12',
        ], 'asset_tag', ImportMode::UPSERT);

        $this->assert($val1->isValid && $val1->action === 'insert', 'Vertieftes CMDB-CI valide: ' . implode('; ', $val1->errors));
        $ci1Id = $cmdb->executeInsert('configuration_item', $val1->normalizedData, 1);

        $assignRows = array_values($pdo->tables['ci_user_assignments'] ?? []);
        $this->assertSame(1, count($assignRows), 'Persönliche CI-Ausgabehistorie angelegt');
        $this->assertSame(2, (int) $assignRows[0]['user_id'], 'Zugewiesener Benutzer = agent (ID 2)');
        $this->assertSame(null, $assignRows[0]['unassigned_at'] ?? null, 'Aktive Zuweisung ist offen');

        $valUpd = $cmdb->validateRow('configuration_item', [
            'asset_tag'           => 'INV-DB-01',
            'assigned_user_email' => 'req@serviceanker.local',
        ], 'asset_tag', ImportMode::UPSERT);
        $this->assert($valUpd->isValid && $valUpd->action === 'update', 'Update auf assigned_user_email valide');
        $cmdb->executeUpdate('configuration_item', $ci1Id, $valUpd->normalizedData, 1);

        $assignAfter = array_values($pdo->tables['ci_user_assignments'] ?? []);
        $this->assertSame(2, count($assignAfter), 'Wechsel der persönlichen Zuweisung historisiert');
        $this->assert(($assignAfter[0]['unassigned_at'] ?? null) !== null, 'Vorherige Zuweisung geschlossen');
        $this->assertSame(3, (int) $assignAfter[1]['user_id'], 'Neue Zuweisung gehört zu req (ID 3)');

        $exported = $cmdb->getExportData('configuration_item', ['security_criticality' => 'very_high']);
        $this->assertSame(1, count($exported), 'Filter security_criticality=very_high liefert genau 1 CI');
        $this->assertSame('RZ Nord', $exported[0]['location_path'], 'Export löst location_path auf');
        $this->assertSame('VTR-100', $exported[0]['contract_numbers'], 'Export enthält inline contract_numbers');
        $this->assertSame('32', $exported[0]['attr:cpu_cores'], 'Export expandiert dynamisches attr:cpu_cores');
        $this->assertSame('SN-9911', $exported[0]['serial_number'], 'Export enthält serial_number');

        $cmdb->executeInsert('configuration_item', [
            'name' => 'erp-app', 'ci_number' => 'CI-SW-001', 'type' => 'software', 'status' => 'operational',
        ], 1);

        $selfLoop = $cmdb->validateRow('ci_relationship', ['parent_ci' => 'CI-DB-001', 'child_ci' => 'CI-DB-001', 'relation_type' => 'depends_on'], 'parent_ci', ImportMode::UPSERT);
        $this->assert(!$selfLoop->isValid, 'Selbstreferenzierende CI-Beziehung wird blockiert');

        $relOk = $cmdb->validateRow('ci_relationship', ['parent_ci' => 'CI-DB-001', 'child_ci' => 'CI-SW-001', 'relation_type' => 'runs_on'], 'parent_ci', ImportMode::UPSERT);
        $this->assert($relOk->isValid && $relOk->action === 'insert', 'Gültige CI-Beziehung erkannt');
        $cmdb->executeInsert('ci_relationship', $relOk->normalizedData, 1);

        $relDup = $cmdb->validateRow('ci_relationship', ['parent_ci' => 'CI-DB-001', 'child_ci' => 'CI-SW-001', 'relation_type' => 'runs_on'], 'parent_ci', ImportMode::UPSERT);
        $this->assert($relDup->isValid && $relDup->action === 'skip', 'Doppelte CI-Beziehung wird im Upsert übersprungen');

        $relExport = $cmdb->getExportData('ci_relationship', ['relation_type' => 'runs_on']);
        $this->assertSame(1, count($relExport), 'Export ci_relationship liefert 1 Kante');
        $this->assertSame('CI-DB-001', $relExport[0]['parent_ci'], 'Parent-CI-Nummer im Export');
        $this->assertSame('CI-SW-001', $relExport[0]['child_ci'], 'Child-CI-Nummer im Export');
    }

    private function testIrmFiveEntitiesAndSecurityGuards(): void
    {
        $pdo = $this->createSeededPdo();
        $audit = new AuditLogRepository($pdo);
        $now = $this->now->format('Y-m-d H:i:s');

        $pdo->seedRow('configuration_items', ['id' => 10, 'ci_number' => 'CI-ERP-1', 'name' => 'ERP', 'type' => 'software', 'status' => 'operational', 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('irm_entitlements', ['id' => 1, 'ci_id' => 10, 'name' => 'ERP Lesen', 'identifier' => 'erp_read', 'risk_level' => 'low', 'provisioning_type' => 'manual_ticket', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('irm_entitlements', ['id' => 2, 'ci_id' => 10, 'name' => 'ERP AD Gruppe', 'identifier' => 'erp_ad', 'risk_level' => 'high', 'provisioning_type' => 'ldap_group', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('irm_entitlements', ['id' => 3, 'ci_id' => 10, 'name' => 'ServiceAnker Rolle', 'identifier' => 'role:agent', 'risk_level' => 'critical', 'provisioning_type' => 'internal_serviceanker', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $irm = new IrmImportExportHandler($pdo, $audit, $this->clock);
        $irm->setCanManageTechnicalProvisioning(false);
        $irm->setCanManageInternalServiceAnker(false);

        $badPeriod = $irm->validateRow('user_position', [
            'user_email' => 'agent@serviceanker.local', 'position_code' => 'POS-APP-OPS',
            'valid_from' => '2026-06-01', 'valid_until' => '2026-05-01',
        ], 'user_email', ImportMode::UPSERT);
        $this->assert(!$badPeriod->isValid, 'user_position: valid_until < valid_from wird abgelehnt');

        $okUp = $irm->validateRow('user_position', [
            'user_email' => 'agent@serviceanker.local', 'position_code' => 'POS-APP-OPS',
            'is_primary' => '1', 'valid_from' => '2026-01-01',
        ], 'user_email', ImportMode::UPSERT);
        $this->assert($okUp->isValid && $okUp->action === 'insert', 'user_position valide');
        $irm->executeInsert('user_position', $okUp->normalizedData, 1);
        $this->assertSame(1, count($irm->getExportData('user_position', ['is_primary' => '1'])), 'user_position Export liefert 1 Datensatz');

        $blockedSoll = $irm->validateRow('position_entitlement', [
            'position_code' => 'POS-APP-OPS', 'ci_name' => 'ERP', 'entitlement_identifier' => 'role:agent',
        ], 'position_code', ImportMode::UPSERT);
        $this->assert(!$blockedSoll->isValid, 'position_entitlement: internal_serviceanker für Nicht-Admin blockiert');

        $okSoll = $irm->validateRow('position_entitlement', [
            'position_code' => 'POS-APP-OPS', 'ci_name' => 'ERP', 'entitlement_identifier' => 'erp_read',
        ], 'position_code', ImportMode::UPSERT);
        $this->assert($okSoll->isValid && $okSoll->action === 'insert', 'position_entitlement manuell valide');
        $irm->executeInsert('position_entitlement', $okSoll->normalizedData, 1);
        $this->assertSame(1, count($irm->getExportData('position_entitlement')), 'position_entitlement Export liefert 1 Datensatz');

        $blockedInternalIst = $irm->validateRow('irm_user_entitlement', [
            'user_email' => 'agent@serviceanker.local', 'ci_name' => 'ERP', 'entitlement_identifier' => 'role:agent', 'status' => 'active',
        ], 'user_email', ImportMode::UPSERT);
        $this->assert(!$blockedInternalIst->isValid, 'irm_user_entitlement: internal_serviceanker für Nicht-Admin blockiert');

        $blockedLdapIst = $irm->validateRow('irm_user_entitlement', [
            'user_email' => 'agent@serviceanker.local', 'ci_name' => 'ERP', 'entitlement_identifier' => 'erp_ad', 'status' => 'active',
        ], 'user_email', ImportMode::UPSERT);
        $this->assert(!$blockedLdapIst->isValid, 'irm_user_entitlement: aktives ldap_group ohne Technik-Berechtigung blockiert');

        $okIst = $irm->validateRow('irm_user_entitlement', [
            'user_email' => 'agent@serviceanker.local', 'ci_name' => 'ERP', 'entitlement_identifier' => 'erp_read',
            'assignment_type' => 'position_based', 'source_position_code' => 'POS-APP-OPS', 'status' => 'active', 'valid_from' => '2026-01-01',
        ], 'user_email', ImportMode::UPSERT);
        $this->assert($okIst->isValid && $okIst->action === 'insert', 'irm_user_entitlement valide');
        $irm->executeInsert('irm_user_entitlement', $okIst->normalizedData, 1);
        $this->assertSame(1, count($irm->getExportData('irm_user_entitlement', ['status' => 'active'])), 'irm_user_entitlement Export liefert 1 Datensatz');
    }

    private function testContractsAndSoftwareLicensesWithInlineRelations(): void
    {
        $pdo = $this->createSeededPdo();
        $audit = new AuditLogRepository($pdo);
        $now = $this->now->format('Y-m-d H:i:s');
        $pdo->seedRow('configuration_items', ['id' => 20, 'ci_number' => 'CI-SW-20', 'name' => 'M365', 'type' => 'software', 'status' => 'operational', 'created_at' => $now, 'updated_at' => $now]);

        $handler = new ContractImportExportHandler($pdo, $audit, $this->clock);

        $valC1 = $handler->validateRow('contract', [
            'contract_number'        => 'VTR-2026-01',
            'title'                  => 'Microsoft EA',
            'contract_type'          => 'saas',
            'vendor_name'            => 'Microsoft',
            'has_costs'              => '1',
            'cost_amount'            => '12500,50',
            'cost_interval'          => 'yearly',
            'start_date'             => '2026-01-01',
            'end_date'               => '2027-12-31',
            'responsible_user_email' => 'admin@serviceanker.local',
            'linked_ci_numbers'      => 'CI-SW-20',
        ], 'contract_number', ImportMode::UPSERT);
        $this->assert($valC1->isValid, 'Vertrag mit Kosten & CI-Link valide');
        $handler->executeInsert('contract', $valC1->normalizedData, 1);

        $valC2 = $handler->validateRow('contract', [
            'contract_number'        => 'VTR-2026-FREE',
            'title'                  => 'OpenSource Supportvereinbarung',
            'contract_type'          => 'framework',
            'vendor_name'            => 'Community',
            'has_costs'              => '0',
            'cost_amount'            => '999.00',
            'start_date'             => '2026-01-01',
            'responsible_user_email' => 'agent@serviceanker.local',
        ], 'contract_number', ImportMode::UPSERT);
        $this->assert($valC2->isValid && $valC2->normalizedData['cost_amount'] === null, 'Kostenfreier Vertrag ignoriert cost_amount');
        $handler->executeInsert('contract', $valC2->normalizedData, 1);

        $badDates = $handler->validateRow('contract', [
            'contract_number' => 'VTR-BAD', 'title' => 'Bad', 'contract_type' => 'saas', 'vendor_name' => 'X',
            'start_date' => '2026-10-01', 'end_date' => '2026-01-01', 'responsible_user_email' => 'admin@serviceanker.local',
        ], 'contract_number', ImportMode::UPSERT);
        $this->assert(!$badDates->isValid, 'Vertrag mit end_date < start_date abgelehnt');

        $cExport = $handler->getExportData('contract', ['has_costs' => '1']);
        $this->assertSame(1, count($cExport), 'Filter has_costs=1 liefert 1 Vertrag');
        $this->assertSame('CI-SW-20', $cExport[0]['linked_ci_numbers'], 'Export enthält linked_ci_numbers');

        $valLic = $handler->validateRow('software_license', [
            'name'                 => 'M365 E3',
            'publisher'            => 'Microsoft',
            'license_model'        => 'named_user',
            'total_quantity'       => '100',
            'contract_number'      => 'VTR-2026-01',
            'expiry_date'          => '2027-12-31',
            'assigned_user_emails' => 'agent@serviceanker.local; req@serviceanker.local',
            'assigned_ci_numbers'  => 'CI-SW-20',
        ], 'name', ImportMode::UPSERT);
        $this->assert($valLic->isValid, 'Software-Lizenz mit Inline-Zuweisungen valide');
        $handler->executeInsert('software_license', $valLic->normalizedData, 1);

        $licExport = $handler->getExportData('software_license');
        $this->assertSame(1, count($licExport), 'Export liefert 1 Software-Lizenz');
        $this->assertSame('VTR-2026-01', $licExport[0]['contract_number'], 'Vertragsnummer im Lizenz-Export');
        $this->assertSame('agent@serviceanker.local; req@serviceanker.local', $licExport[0]['assigned_user_emails'], 'Zugewiesene Benutzer im Lizenz-Export');
        $this->assertSame('CI-SW-20', $licExport[0]['assigned_ci_numbers'], 'Zugewiesene CIs im Lizenz-Export');
    }

    private function testUsersAndCustomGroupsPrivacyAndFourEyesBlocks(): void
    {
        $pdo = $this->createSeededPdo();
        $audit = new AuditLogRepository($pdo);

        $locHandler = new LocationImportExportHandler($pdo, $audit, $this->clock);
        $locHandler->executeInsert('location', ['parent_id' => null, 'type' => 'site', 'name' => 'Berlin', 'code' => 'BER', 'sort_order' => 10, 'is_active' => 1], 1);

        $handler = new UserImportExportHandler($pdo, $audit, $this->clock);
        $handler->setActorContext(1, true, true);

        foreach (['admin', 'revisor', 'custom_admin_like', 'dual_control_auditor'] as $privRole) {
            $res = $handler->validateRow('user', [
                'email' => "bad_{$privRole}@firma.local", 'username' => "bad_{$privRole}",
                'first_name' => 'Bad', 'last_name' => 'Actor', 'role_slug' => $privRole,
            ], 'email', ImportMode::UPSERT);
            $this->assert(!$res->isValid, "Sicherheitsblockade: Privilegierte Rolle '{$privRole}' darf nicht per Import zugewiesen werden");
        }

        $resDemoteAdmin = $handler->validateRow('user', ['email' => 'admin@serviceanker.local', 'role_slug' => 'agent'], 'email', ImportMode::UPSERT);
        $this->assert(!$resDemoteAdmin->isValid, 'Admin-Rolle darf nicht per Massen-Import geändert werden');

        $resDeactDc = $handler->validateRow('user', ['email' => 'dc@serviceanker.local', 'is_active' => '0'], 'email', ImportMode::UPSERT);
        $this->assert(!$resDeactDc->isValid, 'Benutzer mit 4AP-Rolle darf nicht per Massen-Import deaktiviert werden');

        $resSelfDeact = $handler->validateRow('user', ['email' => 'admin@serviceanker.local', 'is_active' => '0'], 'email', ImportMode::UPSERT);
        $this->assert(!$resSelfDeact->isValid, 'Selbst-Deaktivierung per Import blockiert');

        $resAnon = $handler->validateRow('user', ['email' => 'anon@serviceanker.local', 'first_name' => 'Back'], 'email', ImportMode::UPSERT);
        $this->assert(!$resAnon->isValid, 'DSGVO-anonymisiertes Konto darf nicht per Import geändert werden');

        $okUser = $handler->validateRow('user', [
            'email'         => 'neu@firma.local',
            'username'      => 'neu.user',
            'first_name'    => 'Nora',
            'last_name'     => 'Neu',
            'role_slug'     => 'agent',
            'department'    => 'IT',
            'location_path' => 'BER',
            'group_slugs'   => 'workplace; network',
            'locale'        => 'de',
        ], 'email', ImportMode::UPSERT);
        $this->assert($okUser->isValid && $okUser->action === 'insert', 'Regulärer Benutzer-Import valide: ' . implode('; ', $okUser->errors));
        $newUid = $handler->executeInsert('user', $okUser->normalizedData, 1);

        $dbUser = $pdo->tables['users'][$newUid] ?? null;
        $this->assert(is_array($dbUser) && (int) ($dbUser['must_change_password'] ?? 0) === 1, 'Neuer importierter Benutzer erzwingt Passwortwechsel');
        $this->assert(is_array($dbUser) && strlen((string) ($dbUser['password_hash'] ?? '')) >= 40, 'Kryptographischer Passwort-Hash gesetzt');

        $userExport = $handler->getExportData('user');
        foreach ($userExport as $row) {
            $this->assert(!array_key_exists('password_hash', $row), 'Export enthält niemals password_hash');
            $this->assert(!array_key_exists('totp_secret_encrypted', $row), 'Export enthält niemals totp_secret_encrypted');
            $this->assert(!array_key_exists('totp_recovery_codes_hash', $row), 'Export enthält niemals totp_recovery_codes_hash');
            $this->assert($row['email'] !== 'anon@serviceanker.local', 'Anonymisierter Benutzer im Export ausgeblendet');
            if ($row['email'] === 'neu@firma.local') {
                $this->assertSame('Berlin', $row['location_path'], 'Export enthält location_path');
                $this->assertSame('network; workplace', $row['group_slugs'], 'Export enthält inline group_slugs');
            }
        }

        $okGrp = $handler->validateRow('custom_group', [
            'slug'          => 'cloud-ops',
            'name'          => 'Cloud Operations',
            'member_emails' => 'agent@serviceanker.local; neu@firma.local',
        ], 'slug', ImportMode::UPSERT);
        $this->assert($okGrp->isValid, 'Custom Group mit member_emails valide');
        $handler->executeInsert('custom_group', $okGrp->normalizedData, 1);

        $grpExport = $handler->getExportData('custom_group', ['search' => 'cloud-ops']);
        $this->assertSame(1, count($grpExport), 'Custom Group Export findet cloud-ops');
        $this->assertSame('agent@serviceanker.local; neu@firma.local', $grpExport[0]['member_emails'], 'member_emails im Gruppen-Export');
    }

    private function testKnowledgeBaseImportAndExport(): void
    {
        $pdo = $this->createSeededPdo();
        $handler = new KnowledgeImportExportHandler($pdo, new AuditLogRepository($pdo), $this->clock);

        $val = $handler->validateRow('kb_article', [
            'title'     => 'Übersicht VPN & Zugriff',
            'category'  => 'Netzwerk & VPN',
            'keywords'  => 'vpn, remote',
            'content'   => 'Beschreibung der VPN-Einrichtung.',
            'solution'  => 'Client starten und mit MFA anmelden.',
            'is_public' => '1',
        ], 'slug', ImportMode::UPSERT);
        $this->assert($val->isValid && $val->action === 'insert', 'KB-Artikel valide');
        $this->assertSame('uebersicht-vpn-zugriff', $val->normalizedData['slug'], 'Deutscher Umlaut-Slug automatisch erzeugt');

        $artId = $handler->executeInsert('kb_article', $val->normalizedData, 2);
        $dbArt = $pdo->tables['kb_articles'][$artId] ?? null;
        $this->assertSame(2, (int) ($dbArt['author_id'] ?? 0), 'Autor fällt auf ausführenden Benutzer (ID 2) zurück – kein user_id=1 Fallback');

        $exported = $handler->getExportData('kb_article', ['is_public' => '1', 'category' => 'Netzwerk']);
        $this->assertSame(1, count($exported), 'KB-Export-Filter greifen');
        $this->assertSame('agent@serviceanker.local', $exported[0]['author_email'], 'Autoren-E-Mail im KB-Export');
    }

    private function testServiceDeskMasterDataAndConfidentialIsolation(): void
    {
        $pdo = $this->createSeededPdo();
        $audit = new AuditLogRepository($pdo);
        $now = $this->now->format('Y-m-d H:i:s');

        $pdo->seedRow('canned_responses', ['id' => 1, 'service_center_id' => 1, 'category' => 'IT', 'title' => 'IT Antwort', 'shortcut' => '/it', 'content' => 'Hallo IT', 'is_active' => 1, 'created_by_user_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('canned_responses', ['id' => 2, 'service_center_id' => 3, 'category' => 'HR', 'title' => 'Vertrauliche HR Antwort', 'shortcut' => '/hrsecret', 'content' => 'Streng vertraulich', 'is_active' => 1, 'created_by_user_id' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $sd = new ServiceDeskImportExportHandler($pdo, $audit, $this->clock);
        $this->assert($sd instanceof ActorScopedImportExportHandlerInterface, 'ServiceDeskImportExportHandler implementiert ActorScopedImportExportHandlerInterface');

        $sd->setActorContext(2, false, false);
        $scsAgent = $sd->getExportData('service_center');
        $this->assert(!in_array('hr', array_column($scsAgent, 'slug'), true), 'Vertrauliches HR-SC ist für Nicht-Mitglied im Export verborgen');
        $crAgent = $sd->getExportData('canned_response');
        $this->assertSame(['/it'], array_column($crAgent, 'shortcut'), 'Vertraulicher HR-Textbaustein ist für Nicht-Mitglied im Export verborgen');

        $blockedConfCreate = $sd->validateRow('service_center', [
            'slug' => 'secret-sc', 'code_prefix' => 'SEC', 'name' => 'Secret', 'is_confidential' => '1',
        ], 'slug', ImportMode::UPSERT);
        $this->assert(!$blockedConfCreate->isValid, 'Nicht-Admin darf kein vertrauliches Service-Center anlegen');

        $blockedHrCr = $sd->validateRow('canned_response', [
            'shortcut' => '/hrsecret', 'title' => 'Manipuliert', 'content' => 'Hack',
        ], 'shortcut', ImportMode::UPSERT);
        $this->assert(!$blockedHrCr->isValid, 'Nicht-Mitglied darf Textbaustein eines vertraulichen SCs nicht ändern');

        $registry = $this->buildFullRegistry($pdo);
        $exportService = new ExportService(new ImportExportTemplateRepository($pdo), $registry, $audit, $this->clock, $pdo);
        $docAgent = $exportService->generateAdHocExport(new AdHocExportRequestDto(
            domain:         ImportExportDomain::SERVICE_DESK,
            entityType:     'service_center',
            format:         ExportFormat::JSON,
            selectedFields: ['slug', 'name', 'is_confidential'],
            filters:        [],
            userId:         2,
        ));
        $decodedAgent = json_decode($docAgent->content, true);
        $this->assert(!in_array('hr', array_column($decodedAgent, 'slug'), true), 'ExportService isoliert vertrauliche Service-Center für Agenten');

        $docAdmin = $exportService->generateAdHocExport(new AdHocExportRequestDto(
            domain:         ImportExportDomain::SERVICE_DESK,
            entityType:     'service_center',
            format:         ExportFormat::JSON,
            selectedFields: ['slug', 'name', 'is_confidential'],
            filters:        [],
            userId:         1,
        ));
        $decodedAdmin = json_decode($docAdmin->content, true);
        $this->assert(in_array('hr', array_column($decodedAdmin, 'slug'), true), 'System-Admin sieht vertrauliches HR-SC im Export');

        $sd->setActorContext(1, true, true);
        $valScUpd = $sd->validateRow('service_center', [
            'slug' => 'it', 'custom_group_slugs' => 'workplace; network',
        ], 'slug', ImportMode::UPSERT);
        $this->assert($valScUpd->isValid && $valScUpd->action === 'update', 'Service-Center-Update mit custom_group_slugs valide');
        $sd->executeUpdate('service_center', 1, $valScUpd->normalizedData, 1);

        $ldapStillThere = array_filter($pdo->tables['service_center_groups'] ?? [], static fn(array $r): bool => (int) ($r['service_center_id'] ?? 0) === 1 && ($r['group_type'] ?? '') === 'ldap' && ($r['ldap_group_name'] ?? '') === 'SG_IT_LDAP');
        $this->assertSame(1, count($ldapStillThere), 'Bestehende LDAP-Gruppenzuweisung am Service-Center bleibt erhalten');

        $valCat = $sd->validateRow('ticket_category', [
            'slug' => 'cloud-apps', 'name' => 'Cloud-Anwendungen', 'service_center_slugs' => 'it; it-infra',
        ], 'slug', ImportMode::UPSERT);
        $this->assert($valCat->isValid, 'Ticket-Kategorie mit service_center_slugs valide');
        $sd->executeInsert('ticket_category', $valCat->normalizedData, 1);

        $catExport = $sd->getExportData('ticket_category', ['search' => 'cloud-apps']);
        $this->assertSame(1, count($catExport), 'Kategorie-Export liefert cloud-apps');
        $this->assertSame('it; it-infra', $catExport[0]['service_center_slugs'], 'Inline service_center_slugs korrekt exportiert');
    }

    private function testQuickInspectMismatchViewAndCiRelationshipScope(): void
    {
        $pdo = new F135InMemoryPdo();
        $registry = $this->buildFullRegistry($pdo);
        $audit = new AuditLogRepository($pdo, $this->clock);
        $sampleGen = new DataSampleGeneratorService($registry);

        $tmpDir = sys_get_temp_dir() . '/sa_f135_qi_' . bin2hex(random_bytes(4));
        $importService = new \App\Services\ImportService(
            $pdo,
            new ImportExportTemplateRepository($pdo),
            new \App\Repositories\ImportJobRepository($pdo),
            $audit,
            $registry,
            $this->clock,
            new \App\Services\ImportExport\CsvParser(),
            new \App\Services\ImportExport\JsonParser(),
            $tmpDir,
        );

        // CMDB-Musterdatei versehentlich gegen Zielobjekt Standorte hochladen -> Mismatch-Warnung & strikt Standort-Zielfelder
        $cmdbSample = $sampleGen->generateForEntity(ImportExportDomain::CMDB, 'configuration_item', ExportFormat::CSV);
        $tmpCsv = $tmpDir . '/cmdb_upload.csv';
        file_put_contents($tmpCsv, $cmdbSample->content);

        $quickInspect = $importService->inspectForQuickImport(
            ImportExportDomain::LOCATIONS,
            'location',
            $tmpCsv,
            'sample_cmdb_configuration_item.csv',
            1,
        );

        $this->assertSame(ImportExportDomain::LOCATIONS, $quickInspect->domain, 'Quick-Inspect behält Ziel-Fachbereich locations');
        $this->assertSame('location', $quickInspect->entityType, 'Quick-Inspect behält Zielobjekt location');
        $this->assert(!array_key_exists('asset_tag', $quickInspect->availableFields), 'availableFields für location enthalten kein CMDB-Feld asset_tag');
        $this->assert(array_key_exists('full_path', $quickInspect->availableFields), 'availableFields für location enthalten full_path');

        $templates = [];
        $allowedImportTargets = [];
        $canSaveImportTemplate = true;
        $wizardMode = 'quick';
        $activeTab = 'import_wizard';
        $preview = null;
        $selectedTemplateId = 0;

        ob_start();
        require dirname(__DIR__, 2) . '/views/data/import_wizard.php';
        $renderedHtml = (string) ob_get_clean();

        $this->assert(str_contains($renderedHtml, 'alert-warning'), 'Quick-Inspect-View zeigt Mismatch-Warnbanner bei falscher Fachbereichs-Datei');
        $this->assert(str_contains($renderedHtml, '/data/sample?domain=locations&amp;entity_type=location&amp;format=csv'), 'Quick-Inspect-View bietet direkten Muster-CSV-Download des gewählten Zielobjekts');

        // Cleanup
        foreach (glob($tmpDir . '/staging/*') ?: [] as $f) {
            @unlink($f);
        }
        @unlink($tmpCsv);
        @rmdir($tmpDir . '/staging');
        @rmdir($tmpDir . '/archive');
        @rmdir($tmpDir . '/errors');
        @rmdir($tmpDir);

        // Statische Guard-Prüfung: CMDB-Policy-Nachbewertung im ImportService nur für configuration_item, nicht ci_relationship
        $importSvcSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/ImportService.php');
        $this->assert(
            !str_contains($importSvcSrc, "if (\$template->domain === \\App\\Enums\\ImportExportDomain::CMDB) {"),
            'ImportService begrenzt CMDB-Policy-Nachbewertung strikt auf configuration_item (nicht ci_relationship)'
        );

        // Einheitliche Seiten-Aktionsleiste (.page-toolbar, F-069): Alle 7 /data-Views rendern Reiter konsistent außerhalb der .card
        $dataViews = [
            'templates_import.php',
            'templates_export.php',
            'import_wizard.php',
            'export_index.php',
            'template_form.php',
            'history.php',
            'permissions.php',
        ];
        foreach ($dataViews as $viewFile) {
            $src = (string) file_get_contents(dirname(__DIR__, 2) . '/views/data/' . $viewFile);
            $toolbarPos = strpos($src, 'class="page-toolbar"');
            $tabsPos = strpos($src, "partials/tabs.php");
            $cardPos = strpos($src, 'class="card');
            $this->assert(
                $toolbarPos !== false && $tabsPos !== false && $cardPos !== false && $toolbarPos < $tabsPos && $tabsPos < $cardPos,
                "View views/data/{$viewFile} platziert partials/tabs.php konsistent in .page-toolbar oberhalb der .card"
            );
        }
        $tabsPartialSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/views/data/partials/tabs.php');
        $this->assert(str_contains($tabsPartialSrc, 'data-tabs-nav mb-none'), 'views/data/partials/tabs.php nutzt mb-none gegen doppelten Abstand in .page-toolbar');
    }
}

(new DataDomainExpansionAndRelationsTest())->runAll();
