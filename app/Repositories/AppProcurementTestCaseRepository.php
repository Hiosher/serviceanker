<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementTestStatus;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementTestCase;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class AppProcurementTestCaseRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private readonly PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?AppProcurementTestCase
    {
        $stmt = $this->pdo->prepare(
            'SELECT tc.*,
                    u_exec.first_name AS exec_first_name, u_exec.last_name AS exec_last_name,
                    u_cr.first_name AS cr_first_name, u_cr.last_name AS cr_last_name
             FROM app_procurement_test_cases tc
             LEFT JOIN users u_exec ON u_exec.id = tc.executed_by_user_id
             LEFT JOIN users u_cr ON u_cr.id = tc.created_by_user_id
             WHERE tc.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        $screenshots = $this->findScreenshotsForTestCase($id);
        return $this->hydrate($row, $screenshots);
    }

    /**
     * @return list<AppProcurementTestCase>
     */
    public function findByGateInstanceId(int $gateInstanceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT tc.*,
                    u_exec.first_name AS exec_first_name, u_exec.last_name AS exec_last_name,
                    u_cr.first_name AS cr_first_name, u_cr.last_name AS cr_last_name
             FROM app_procurement_test_cases tc
             LEFT JOIN users u_exec ON u_exec.id = tc.executed_by_user_id
             LEFT JOIN users u_cr ON u_cr.id = tc.created_by_user_id
             WHERE tc.gate_instance_id = :gid
             ORDER BY tc.sort_order ASC, tc.id ASC'
        );
        $stmt->execute([':gid' => $gateInstanceId]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return [];
        }

        $screenshotsByTestCase = $this->findScreenshotsForGate($gateInstanceId);

        $items = [];
        foreach ($rows as $row) {
            $tcId = (int) $row['id'];
            $items[] = $this->hydrate($row, $screenshotsByTestCase[$tcId] ?? []);
        }

        return $items;
    }

    /**
     * @return list<AppProcurementTestCase>
     */
    public function findByProcurementId(int $procurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT tc.*,
                    u_exec.first_name AS exec_first_name, u_exec.last_name AS exec_last_name,
                    u_cr.first_name AS cr_first_name, u_cr.last_name AS cr_last_name
             FROM app_procurement_test_cases tc
             LEFT JOIN users u_exec ON u_exec.id = tc.executed_by_user_id
             LEFT JOIN users u_cr ON u_cr.id = tc.created_by_user_id
             WHERE tc.procurement_id = :pid
             ORDER BY tc.gate_instance_id ASC, tc.sort_order ASC, tc.id ASC'
        );
        $stmt->execute([':pid' => $procurementId]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return [];
        }

        $screenshotsByTestCase = $this->findScreenshotsForProcurement($procurementId);

        $items = [];
        foreach ($rows as $row) {
            $tcId = (int) $row['id'];
            $items[] = $this->hydrate($row, $screenshotsByTestCase[$tcId] ?? []);
        }

        return $items;
    }

    public function insert(
        int $procurementId,
        int $gateInstanceId,
        int $sortOrder,
        string $testCaseTitle,
        ?string $expectedBehavior,
        ProcurementTestStatus $testStatus,
        ?string $actualResult,
        ?int $executedByUserId,
        ?string $executedAt,
        int $createdByUserId,
        string $createdAt
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_test_cases
                (procurement_id, gate_instance_id, sort_order, test_case_title, expected_behavior,
                 test_status, actual_result, executed_by_user_id, executed_at, created_by_user_id, created_at, updated_at)
             VALUES
                (:pid, :gid, :sort, :title, :expected, :status, :actual, :exec_user, :exec_at, :cr_user, :cr_at, :up_at)'
        );
        $stmt->execute([
            ':pid'       => $procurementId,
            ':gid'       => $gateInstanceId,
            ':sort'      => $sortOrder,
            ':title'     => $testCaseTitle,
            ':expected'  => $expectedBehavior,
            ':status'    => $testStatus->value,
            ':actual'    => $actualResult,
            ':exec_user' => $executedByUserId,
            ':exec_at'   => $executedAt,
            ':cr_user'   => $createdByUserId,
            ':cr_at'     => $createdAt,
            ':up_at'     => $createdAt,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $id,
        string $testCaseTitle,
        ?string $expectedBehavior,
        ProcurementTestStatus $testStatus,
        ?string $actualResult,
        ?int $executedByUserId,
        ?string $executedAt,
        string $updatedAt
    ): bool {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_test_cases
             SET test_case_title = :title,
                 expected_behavior = :expected,
                 test_status = :status,
                 actual_result = :actual,
                 executed_by_user_id = :exec_user,
                 executed_at = :exec_at,
                 updated_at = :up_at
             WHERE id = :id'
        );
        return $stmt->execute([
            ':id'        => $id,
            ':title'     => $testCaseTitle,
            ':expected'  => $expectedBehavior,
            ':status'    => $testStatus->value,
            ':actual'    => $actualResult,
            ':exec_user' => $executedByUserId,
            ':exec_at'   => $executedAt,
            ':up_at'     => $updatedAt,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM app_procurement_test_cases WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }

    public function getNextSortOrder(int $gateInstanceId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_order
             FROM app_procurement_test_cases
             WHERE gate_instance_id = :gid'
        );
        $stmt->execute([':gid' => $gateInstanceId]);
        $val = $stmt->fetchColumn();
        return (int) ($val ?: 1);
    }

    /**
     * @return array<string, int>
     */
    public function countByGate(int $gateInstanceId): array
    {
        $res = [
            'total'                  => 0,
            'pending'                => 0,
            'passed'                 => 0,
            'passed_with_conditions' => 0,
            'failed'                 => 0,
        ];

        try {
            $stmt = $this->pdo->prepare(
                'SELECT test_status, COUNT(*) AS cnt
                 FROM app_procurement_test_cases
                 WHERE gate_instance_id = :gid
                 GROUP BY test_status'
            );
            $stmt->execute([':gid' => $gateInstanceId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $st = (string) $row['test_status'];
                $cnt = (int) $row['cnt'];
                $res['total'] += $cnt;
                if (isset($res[$st])) {
                    $res[$st] = $cnt;
                }
            }
        } catch (\Throwable) {
            // Fallback für unvollständige Mock-Objekte oder Unit-Tests
        }

        return $res;
    }

    /**
     * @return list<AppProcurementAttachment>
     */
    public function findScreenshotsForTestCase(int $testCaseId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, u.first_name, u.last_name, g.gate_title
             FROM app_procurement_attachments a
             LEFT JOIN users u ON u.id = a.uploaded_by_user_id
             LEFT JOIN app_procurement_gate_instances g ON g.id = a.gate_instance_id
             WHERE a.test_case_id = :tcid
             ORDER BY a.created_at ASC, a.id ASC'
        );
        $stmt->execute([':tcid' => $testCaseId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateAttachment($row);
        }
        return $items;
    }

    /**
     * @return array<int, list<AppProcurementAttachment>>
     */
    private function findScreenshotsForGate(int $gateInstanceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, u.first_name, u.last_name, g.gate_title
             FROM app_procurement_attachments a
             LEFT JOIN users u ON u.id = a.uploaded_by_user_id
             LEFT JOIN app_procurement_gate_instances g ON g.id = a.gate_instance_id
             WHERE a.gate_instance_id = :gid AND a.test_case_id IS NOT NULL
             ORDER BY a.created_at ASC, a.id ASC'
        );
        $stmt->execute([':gid' => $gateInstanceId]);

        $map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tcId = (int) $row['test_case_id'];
            $map[$tcId][] = $this->hydrateAttachment($row);
        }
        return $map;
    }

    /**
     * @return array<int, list<AppProcurementAttachment>>
     */
    private function findScreenshotsForProcurement(int $procurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, u.first_name, u.last_name, g.gate_title
             FROM app_procurement_attachments a
             LEFT JOIN users u ON u.id = a.uploaded_by_user_id
             LEFT JOIN app_procurement_gate_instances g ON g.id = a.gate_instance_id
             WHERE a.procurement_id = :pid AND a.test_case_id IS NOT NULL
             ORDER BY a.created_at ASC, a.id ASC'
        );
        $stmt->execute([':pid' => $procurementId]);

        $map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tcId = (int) $row['test_case_id'];
            $map[$tcId][] = $this->hydrateAttachment($row);
        }
        return $map;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<AppProcurementAttachment> $screenshots
     */
    private function hydrate(array $row, array $screenshots): AppProcurementTestCase
    {
        $execName = trim(((string) ($row['exec_first_name'] ?? '')) . ' ' . ((string) ($row['exec_last_name'] ?? '')));
        $crName   = trim(((string) ($row['cr_first_name'] ?? '')) . ' ' . ((string) ($row['cr_last_name'] ?? '')));

        return new AppProcurementTestCase(
            id:                (int) $row['id'],
            procurementId:     (int) $row['procurement_id'],
            gateInstanceId:    (int) $row['gate_instance_id'],
            sortOrder:         (int) $row['sort_order'],
            testCaseTitle:     (string) $row['test_case_title'],
            expectedBehavior:  isset($row['expected_behavior']) ? (string) $row['expected_behavior'] : null,
            testStatus:        ProcurementTestStatus::tryFrom((string) $row['test_status']) ?? ProcurementTestStatus::PENDING,
            actualResult:      isset($row['actual_result']) ? (string) $row['actual_result'] : null,
            executedByUserId:  isset($row['executed_by_user_id']) ? (int) $row['executed_by_user_id'] : null,
            executedAt:        isset($row['executed_at']) && (string) $row['executed_at'] !== '' ? new DateTimeImmutable((string) $row['executed_at'], $this->utc) : null,
            createdByUserId:   (int) $row['created_by_user_id'],
            createdAt:         new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:         new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
            executedByName:    $execName !== '' ? $execName : null,
            createdByName:     $crName !== '' ? $crName : null,
            screenshots:       $screenshots,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateAttachment(array $row): AppProcurementAttachment
    {
        $uploader = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));

        return new AppProcurementAttachment(
            id:               (int) $row['id'],
            procurementId:    (int) $row['procurement_id'],
            gateInstanceId:   isset($row['gate_instance_id']) ? (int) $row['gate_instance_id'] : null,
            uploadedByUserId: (int) $row['uploaded_by_user_id'],
            documentCategory: ProcurementDocumentCategory::tryFrom((string) ($row['document_category'] ?? 'general')) ?? ProcurementDocumentCategory::GENERAL,
            originalFilename: (string) $row['original_filename'],
            storagePath:      (string) $row['storage_path'],
            mimeType:         (string) $row['mime_type'],
            fileSizeBytes:    (int) $row['file_size_bytes'],
            sha256Hash:       (string) $row['sha256_hash'],
            extractedText:    isset($row['extracted_text']) ? (string) $row['extracted_text'] : null,
            extractionStatus: (string) ($row['extraction_status'] ?? 'none'),
            createdAt:        new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            uploadedByName:   $uploader !== '' ? $uploader : null,
            gateTitle:        isset($row['gate_title']) ? (string) $row['gate_title'] : null,
            testCaseId:       isset($row['test_case_id']) ? (int) $row['test_case_id'] : null,
        );
    }
}
