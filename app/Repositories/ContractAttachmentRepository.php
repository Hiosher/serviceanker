<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ContractDocumentCategory;
use App\Models\ContractAttachment;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class ContractAttachmentRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function insert(
        int $contractId,
        int $uploadedByUserId,
        ContractDocumentCategory $documentCategory,
        ?string $description,
        string $originalFilename,
        string $storedFilename,
        string $mimeType,
        int $fileSizeBytes,
        string $sha256Hash,
        ?DateTimeImmutable $createdAt = null,
    ): int {
        $nowStr = ($createdAt ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `contract_attachments` (
                `contract_id`,
                `uploaded_by_user_id`,
                `document_category`,
                `description`,
                `original_filename`,
                `stored_filename`,
                `mime_type`,
                `file_size_bytes`,
                `sha256_hash`,
                `created_at`
            ) VALUES (
                :contract_id,
                :uploaded_by_user_id,
                :document_category,
                :description,
                :original_filename,
                :stored_filename,
                :mime_type,
                :file_size_bytes,
                :sha256_hash,
                :created_at
            )
        ");

        $stmt->execute([
            ':contract_id'         => $contractId,
            ':uploaded_by_user_id' => $uploadedByUserId,
            ':document_category'   => $documentCategory->value,
            ':description'         => $description,
            ':original_filename'   => $originalFilename,
            ':stored_filename'     => $storedFilename,
            ':mime_type'           => $mimeType,
            ':file_size_bytes'     => $fileSizeBytes,
            ':sha256_hash'         => $sha256Hash,
            ':created_at'          => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $id): ?ContractAttachment
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ca.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `uploaded_by_name`
            FROM `contract_attachments` ca
            LEFT JOIN `users` u ON ca.`uploaded_by_user_id` = u.`id`
            WHERE ca.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? ContractAttachment::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<ContractAttachment>
     */
    public function findByContractId(int $contractId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ca.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `uploaded_by_name`
            FROM `contract_attachments` ca
            LEFT JOIN `users` u ON ca.`uploaded_by_user_id` = u.`id`
            WHERE ca.`contract_id` = :contract_id
            ORDER BY ca.`created_at` DESC, ca.`id` DESC
        ");
        $stmt->execute([':contract_id' => $contractId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = ContractAttachment::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * Liefert alle vorhandenen Dokumentkategorien für einen Vertrag (für Policy-Prüfungen).
     *
     * @return list<string>
     */
    public function findCategoriesForContract(int $contractId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT `document_category`
            FROM `contract_attachments`
            WHERE `contract_id` = :contract_id
        ");
        $stmt->execute([':contract_id' => $contractId]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return is_array($rows) ? array_values(array_map('strval', $rows)) : [];
    }

    /**
     * @return list<string>
     */
    public function findStoredFilenamesByContractId(int $contractId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT `stored_filename`
            FROM `contract_attachments`
            WHERE `contract_id` = :contract_id
        ");
        $stmt->execute([':contract_id' => $contractId]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return is_array($rows) ? array_values(array_map('strval', $rows)) : [];
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `contract_attachments` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }
}
