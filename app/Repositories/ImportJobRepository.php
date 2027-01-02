<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\ImportJob;
use PDO;

class ImportJobRepository
{
    public function __construct(
        private PDO $pdo
    ) {}

    public function findById(int $id): ?ImportJob
    {
        $stmt = $this->pdo->prepare("
            SELECT j.*, 
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                   t.name AS template_name
            FROM `import_jobs` j
            LEFT JOIN `users` u ON j.user_id = u.id
            LEFT JOIN `import_export_templates` t ON j.template_id = t.id
            WHERE j.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ImportJob::fromDatabaseRow($row) : null;
    }

    /**
     * @param list<string>|null $allowedDomains
     * @param list<array{domain: string, entity_type: string}>|null $allowedEntityKeys
     * @return list<ImportJob>
     */
    public function findAll(
        ?string $domain = null,
        int $limit = 50,
        int $offset = 0,
        ?array $allowedDomains = null,
        ?array $allowedEntityKeys = null,
    ): array {
        $sql = "
            SELECT j.*, 
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                   t.name AS template_name
            FROM `import_jobs` j
            LEFT JOIN `users` u ON j.user_id = u.id
            LEFT JOIN `import_export_templates` t ON j.template_id = t.id
            WHERE 1=1
        ";
        $params = [];

        if ($allowedEntityKeys !== null) {
            if ($allowedEntityKeys === []) {
                $sql .= " AND 1 = 0";
            } else {
                $pairs = [];
                foreach (array_values($allowedEntityKeys) as $idx => $pair) {
                    $dk = ':ek_d_' . $idx;
                    $ek = ':ek_e_' . $idx;
                    $pairs[] = "(j.domain = {$dk} AND j.entity_type = {$ek})";
                    $params[$dk] = $pair['domain'];
                    $params[$ek] = $pair['entity_type'];
                }
                $sql .= " AND (" . implode(' OR ', $pairs) . ")";
            }
        } elseif ($allowedDomains !== null) {
            if ($allowedDomains === []) {
                $sql .= " AND 1 = 0";
            } else {
                $placeholders = [];
                foreach (array_values($allowedDomains) as $idx => $d) {
                    $key = ':ad_' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = $d;
                }
                $sql .= " AND j.domain IN (" . implode(', ', $placeholders) . ")";
            }
        }

        if ($domain !== null && $domain !== '') {
            $sql .= " AND j.domain = :domain";
            $params[':domain'] = $domain;
        }

        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);
        $sql .= " ORDER BY j.created_at DESC, j.id DESC LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $jobs = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $jobs[] = ImportJob::fromDatabaseRow($row);
        }

        return $jobs;
    }

    /**
     * @param list<string>|null $allowedDomains
     * @param list<array{domain: string, entity_type: string}>|null $allowedEntityKeys
     */
    public function countAll(
        ?string $domain = null,
        ?array $allowedDomains = null,
        ?array $allowedEntityKeys = null,
    ): int {
        $sql = "SELECT COUNT(*) FROM `import_jobs` WHERE 1=1";
        $params = [];

        if ($allowedEntityKeys !== null) {
            if ($allowedEntityKeys === []) {
                $sql .= " AND 1 = 0";
            } else {
                $pairs = [];
                foreach (array_values($allowedEntityKeys) as $idx => $pair) {
                    $dk = ':ek_d_' . $idx;
                    $ek = ':ek_e_' . $idx;
                    $pairs[] = "(domain = {$dk} AND entity_type = {$ek})";
                    $params[$dk] = $pair['domain'];
                    $params[$ek] = $pair['entity_type'];
                }
                $sql .= " AND (" . implode(' OR ', $pairs) . ")";
            }
        } elseif ($allowedDomains !== null) {
            if ($allowedDomains === []) {
                $sql .= " AND 1 = 0";
            } else {
                $placeholders = [];
                foreach (array_values($allowedDomains) as $idx => $d) {
                    $key = ':ad_' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = $d;
                }
                $sql .= " AND domain IN (" . implode(', ', $placeholders) . ")";
            }
        }

        if ($domain !== null && $domain !== '') {
            $sql .= " AND domain = :domain";
            $params[':domain'] = $domain;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        $errorSummary = isset($data['error_summary']) && is_array($data['error_summary'])
            ? json_encode($data['error_summary'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            : ($data['error_summary'] ?? null);

        $stmt = $this->pdo->prepare("
            INSERT INTO `import_jobs` (
                `template_id`, `domain`, `entity_type`, `mode`, `transaction_mode`,
                `status`, `source_filename`, `stored_filepath`, `file_hash_sha256`,
                `total_rows`, `inserted_rows`, `updated_rows`, `skipped_rows`,
                `failed_rows`, `error_summary`, `error_filepath`, `user_id`,
                `created_at`, `completed_at`
            ) VALUES (
                :template_id, :domain, :entity_type, :mode, :transaction_mode,
                :status, :source_filename, :stored_filepath, :file_hash_sha256,
                :total_rows, :inserted_rows, :updated_rows, :skipped_rows,
                :failed_rows, :error_summary, :error_filepath, :user_id,
                :created_at, :completed_at
            )
        ");

        $stmt->execute([
            ':template_id'      => $data['template_id'] ?? null,
            ':domain'           => $data['domain'],
            ':entity_type'      => $data['entity_type'],
            ':mode'             => $data['mode'],
            ':transaction_mode' => $data['transaction_mode'],
            ':status'           => $data['status'],
            ':source_filename'  => $data['source_filename'],
            ':stored_filepath'  => $data['stored_filepath'],
            ':file_hash_sha256' => $data['file_hash_sha256'],
            ':total_rows'       => (int) ($data['total_rows'] ?? 0),
            ':inserted_rows'    => (int) ($data['inserted_rows'] ?? 0),
            ':updated_rows'     => (int) ($data['updated_rows'] ?? 0),
            ':skipped_rows'     => (int) ($data['skipped_rows'] ?? 0),
            ':failed_rows'      => (int) ($data['failed_rows'] ?? 0),
            ':error_summary'    => $errorSummary,
            ':error_filepath'   => $data['error_filepath'] ?? null,
            ':user_id'          => (int) $data['user_id'],
            ':created_at'       => $data['created_at'] ?? gmdate('Y-m-d H:i:s'),
            ':completed_at'     => $data['completed_at'] ?? null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $allowedColumns = [
            'status',
            'inserted_rows',
            'updated_rows',
            'skipped_rows',
            'failed_rows',
            'error_summary',
            'error_filepath',
            'completed_at',
        ];
        $fields = [];
        $params = [':id' => $id];

        foreach ($data as $key => $value) {
            if (!in_array((string) $key, $allowedColumns, true)) {
                throw new \InvalidArgumentException("Unzulaessiges Update-Feld fuer ImportJob: {$key}");
            }
            if ($key === 'error_summary' && is_array($value)) {
                $value = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
            $fields[] = "`{$key}` = :{$key}";
            $params[":{$key}"] = $value;
        }

        if (empty($fields)) {
            return;
        }

        $sql = "UPDATE `import_jobs` SET " . implode(', ', $fields) . " WHERE `id` = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }
}
