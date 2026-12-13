<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Vulnerability\CiSoftwareComponentDto;
use App\Models\CiSoftwareComponent;
use DateTimeImmutable;
use PDO;

final readonly class CiSoftwareComponentRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /** @return list<CiSoftwareComponent> */
    public function findByCiId(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT sw.*, ci.`name` AS ci_name, ci.`ci_number`
            FROM `ci_software_components` sw
            LEFT JOIN `configuration_items` ci ON ci.`id` = sw.`ci_id`
            WHERE sw.`ci_id` = :ci_id
            ORDER BY sw.`product` ASC, sw.`version` ASC
        ");
        $stmt->execute([':ci_id' => $ciId]);
        return array_map(
            static fn(array $r): CiSoftwareComponent => CiSoftwareComponent::fromDatabaseRow($r),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /** @return list<CiSoftwareComponent> */
    public function findAll(int $limit = 5000): array
    {
        $safeLimit = max(1, min(20000, $limit));
        $stmt = $this->pdo->prepare("
            SELECT sw.*, ci.`name` AS ci_name, ci.`ci_number`
            FROM `ci_software_components` sw
            INNER JOIN `configuration_items` ci ON ci.`id` = sw.`ci_id`
            ORDER BY sw.`ci_id` ASC, sw.`product` ASC
            LIMIT {$safeLimit}
        ");
        $stmt->execute();
        return array_map(
            static fn(array $r): CiSoftwareComponent => CiSoftwareComponent::fromDatabaseRow($r),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * Lädt alle Software-Komponenten aktiver (nicht stillgelegter) CMDB-CIs für den Bestands-Vollabgleich (F-086).
     *
     * @return list<CiSoftwareComponent>
     */
    public function findAllActiveForCorrelation(): array
    {
        $stmt = $this->pdo->query("
            SELECT sw.*, ci.`name` AS ci_name, ci.`ci_number`
            FROM `ci_software_components` sw
            INNER JOIN `configuration_items` ci ON ci.`id` = sw.`ci_id`
            WHERE ci.`status` NOT IN ('decommissioned', 'retired')
            ORDER BY sw.`ci_id` ASC, sw.`id` ASC
        ");
        return array_map(
            static fn(array $r): CiSoftwareComponent => CiSoftwareComponent::fromDatabaseRow($r),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /** @return list<CiSoftwareComponent> */
    public function findWithPurl(int $limit = 2000): array
    {
        $safeLimit = max(1, min(10000, $limit));
        $stmt = $this->pdo->prepare("
            SELECT sw.*, ci.`name` AS ci_name, ci.`ci_number`
            FROM `ci_software_components` sw
            INNER JOIN `configuration_items` ci ON ci.`id` = sw.`ci_id`
            WHERE sw.`purl` IS NOT NULL AND sw.`purl` <> ''
            ORDER BY sw.`id` ASC
            LIMIT {$safeLimit}
        ");
        $stmt->execute();
        return array_map(
            static fn(array $r): CiSoftwareComponent => CiSoftwareComponent::fromDatabaseRow($r),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    public function findById(int $id): ?CiSoftwareComponent
    {
        $stmt = $this->pdo->prepare("
            SELECT sw.*, ci.`name` AS ci_name, ci.`ci_number`
            FROM `ci_software_components` sw
            LEFT JOIN `configuration_items` ci ON ci.`id` = sw.`ci_id`
            WHERE sw.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? CiSoftwareComponent::fromDatabaseRow($row) : null;
    }

    public function upsertComponent(CiSoftwareComponentDto $dto, DateTimeImmutable $nowUtc): array
    {
        $nowStr = $nowUtc->format('Y-m-d H:i:s');
        $existingId = $this->findExistingId($dto);

        if ($existingId !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE `ci_software_components`
                SET `vendor` = :vendor,
                    `version` = :version,
                    `cpe23` = :cpe23,
                    `purl` = :purl,
                    `ecosystem` = :eco,
                    `source_type` = :src,
                    `sbom_document_name` = :doc,
                    `sbom_document_hash` = :hash,
                    `last_seen_at` = :last_seen,
                    `updated_at` = :upd
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':vendor'    => $dto->vendor,
                ':version'   => $dto->version,
                ':cpe23'     => $dto->cpe23,
                ':purl'      => $dto->purl,
                ':eco'       => $dto->ecosystem,
                ':src'       => $dto->sourceType->value,
                ':doc'       => $dto->sbomDocumentName,
                ':hash'      => $dto->sbomDocumentHash,
                ':last_seen' => $nowStr,
                ':upd'       => $nowStr,
                ':id'        => $existingId,
            ]);
            return ['id' => $existingId, 'action' => 'updated'];
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_software_components`
                (`ci_id`, `vendor`, `product`, `version`, `cpe23`, `purl`, `ecosystem`,
                 `source_type`, `sbom_document_name`, `sbom_document_hash`,
                 `first_seen_at`, `last_seen_at`, `created_at`, `updated_at`)
            VALUES
                (:ci_id, :vendor, :product, :version, :cpe23, :purl, :eco,
                 :src, :doc, :hash, :fs, :ls, :ca, :ua)
        ");
        $stmt->execute([
            ':ci_id'   => $dto->ciId,
            ':vendor'  => $dto->vendor,
            ':product' => $dto->product,
            ':version' => $dto->version,
            ':cpe23'   => $dto->cpe23,
            ':purl'    => $dto->purl,
            ':eco'     => $dto->ecosystem,
            ':src'     => $dto->sourceType->value,
            ':doc'     => $dto->sbomDocumentName,
            ':hash'    => $dto->sbomDocumentHash,
            ':fs'      => $nowStr,
            ':ls'      => $nowStr,
            ':ca'      => $nowStr,
            ':ua'      => $nowStr,
        ]);

        return ['id' => (int) $this->pdo->lastInsertId(), 'action' => 'inserted'];
    }

    /**
     * Entfernt veraltete SBOM-Komponenten eines Dokuments, die im neuen SBOM-Stand nicht mehr vorkommen.
     *
     * @param list<int> $retainedIds
     */
    public function pruneStaleSbomComponents(int $ciId, string $sourceType, ?string $docName, array $retainedIds): int
    {
        $sql = "DELETE FROM `ci_software_components` WHERE `ci_id` = :ci_id AND `source_type` = :src";
        $params = [':ci_id' => $ciId, ':src' => $sourceType];

        if ($docName !== null && $docName !== '') {
            $sql .= " AND `sbom_document_name` = :doc";
            $params[':doc'] = $docName;
        }
        if ($retainedIds !== []) {
            $placeholders = [];
            foreach (array_values($retainedIds) as $i => $rid) {
                $k = ':rid_' . $i;
                $placeholders[] = $k;
                $params[$k] = $rid;
            }
            $sql .= ' AND `id` NOT IN (' . implode(', ', $placeholders) . ')';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `ci_software_components` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    private function findExistingId(CiSoftwareComponentDto $dto): ?int
    {
        if ($dto->purl !== null && $dto->purl !== '') {
            $stmt = $this->pdo->prepare("
                SELECT `id` FROM `ci_software_components`
                WHERE `ci_id` = :ci_id AND `purl` = :purl
                LIMIT 1
            ");
            $stmt->execute([':ci_id' => $dto->ciId, ':purl' => $dto->purl]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }

        if ($dto->cpe23 !== null && $dto->cpe23 !== '') {
            $stmt = $this->pdo->prepare("
                SELECT `id` FROM `ci_software_components`
                WHERE `ci_id` = :ci_id AND `cpe23` = :cpe
                LIMIT 1
            ");
            $stmt->execute([':ci_id' => $dto->ciId, ':cpe' => $dto->cpe23]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }

        $stmt = $this->pdo->prepare("
            SELECT `id` FROM `ci_software_components`
            WHERE `ci_id` = :ci_id AND LOWER(`product`) = LOWER(:prod)
              AND COALESCE(LOWER(`vendor`), '') = COALESCE(LOWER(:vendor), '')
              AND COALESCE(`version`, '') = COALESCE(:ver, '')
            LIMIT 1
        ");
        $stmt->execute([
            ':ci_id'  => $dto->ciId,
            ':prod'   => $dto->product,
            ':vendor' => $dto->vendor ?? '',
            ':ver'    => $dto->version ?? '',
        ]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }
}
