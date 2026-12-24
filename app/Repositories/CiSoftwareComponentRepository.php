<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Vulnerability\CiSoftwareComponentDto;
use App\DTOs\Vulnerability\CiSoftwareComponentFilterDto;
use App\DTOs\Vulnerability\SbomDocumentSummaryDto;
use App\Enums\SoftwareComponentSource;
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

    /**
     * Paginierte & gefilterte Suche in den Software-/SBOM-Komponenten eines CIs (F-108).
     * Nutzt Multi-DBMS-portables `LIKE ... ESCAPE '!'` ohne doppelte benannte PDO-Parameter.
     *
     * @return array{items: list<CiSoftwareComponent>, total: int}
     */
    public function searchByCiId(CiSoftwareComponentFilterDto $filter): array
    {
        $where = ['sw.`ci_id` = :ci_id'];
        $params = [':ci_id' => $filter->ciId];

        if ($filter->ecosystem !== null && trim($filter->ecosystem) !== '') {
            $where[] = 'LOWER(COALESCE(sw.`ecosystem`, \'\')) = :eco';
            $params[':eco'] = strtolower(trim($filter->ecosystem));
        }

        if ($filter->documentName !== null && trim($filter->documentName) !== '') {
            $doc = trim($filter->documentName);
            if ($doc === '__manual__') {
                $where[] = '(sw.`sbom_document_name` IS NULL OR sw.`sbom_document_name` = \'\')';
            } else {
                $where[] = 'sw.`sbom_document_name` = :doc_name';
                $params[':doc_name'] = $doc;
            }
        }

        if ($filter->search !== null && trim($filter->search) !== '') {
            $needle = '%' . self::escapeLike(strtolower(trim($filter->search))) . '%';
            $where[] = "(LOWER(sw.`product`) LIKE :sq1 ESCAPE '!'
                OR LOWER(COALESCE(sw.`vendor`, '')) LIKE :sq2 ESCAPE '!'
                OR LOWER(COALESCE(sw.`version`, '')) LIKE :sq3 ESCAPE '!'
                OR LOWER(COALESCE(sw.`purl`, '')) LIKE :sq4 ESCAPE '!'
                OR LOWER(COALESCE(sw.`cpe23`, '')) LIKE :sq5 ESCAPE '!')";
            $params[':sq1'] = $needle;
            $params[':sq2'] = $needle;
            $params[':sq3'] = $needle;
            $params[':sq4'] = $needle;
            $params[':sq5'] = $needle;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `ci_software_components` sw WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        if ($total === 0) {
            return ['items' => [], 'total' => 0];
        }

        $limit = max(1, min(250, $filter->perPage));
        $offset = $filter->offset();

        $dataStmt = $this->pdo->prepare("
            SELECT sw.*, ci.`name` AS ci_name, ci.`ci_number`
            FROM `ci_software_components` sw
            LEFT JOIN `configuration_items` ci ON ci.`id` = sw.`ci_id`
            WHERE {$whereSql}
            ORDER BY sw.`product` ASC, sw.`version` ASC, sw.`id` ASC
            LIMIT {$limit} OFFSET {$offset}
        ");
        $dataStmt->execute($params);

        $items = array_map(
            static fn(array $r): CiSoftwareComponent => CiSoftwareComponent::fromDatabaseRow($r),
            $dataStmt->fetchAll(PDO::FETCH_ASSOC)
        );

        return ['items' => $items, 'total' => $total];
    }

    public function countByCiId(int $ciId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `ci_software_components` WHERE `ci_id` = :ci_id");
        $stmt->execute([':ci_id' => $ciId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Aggregiert alle importierten SBOM-Dokumente an einem CI (Dokumentname, Format, Hash, Anzahl, Stand, F-108).
     *
     * @return list<SbomDocumentSummaryDto>
     */
    public function findDocumentSummariesByCiId(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT `source_type`,
                   `sbom_document_name`,
                   MAX(`sbom_document_hash`) AS `sbom_document_hash`,
                   COUNT(*) AS `component_count`,
                   MAX(`last_seen_at`) AS `last_seen_at`
            FROM `ci_software_components`
            WHERE `ci_id` = :ci_id
              AND `sbom_document_name` IS NOT NULL
              AND `sbom_document_name` <> ''
            GROUP BY `source_type`, `sbom_document_name`
            ORDER BY MAX(`last_seen_at`) DESC, `sbom_document_name` ASC
        ");
        $stmt->execute([':ci_id' => $ciId]);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = new SbomDocumentSummaryDto(
                documentName:   (string) $row['sbom_document_name'],
                sourceType:     SoftwareComponentSource::tryFrom((string) $row['source_type']) ?? SoftwareComponentSource::SBOM_CYCLONEDX,
                documentHash:   isset($row['sbom_document_hash']) && $row['sbom_document_hash'] !== '' ? (string) $row['sbom_document_hash'] : null,
                componentCount: (int) $row['component_count'],
                lastSeenAt:     new DateTimeImmutable((string) ($row['last_seen_at'] ?? 'now')),
            );
        }
        return $out;
    }

    /** @return list<string> */
    public function findDistinctEcosystemsByCiId(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT LOWER(`ecosystem`) AS `eco`
            FROM `ci_software_components`
            WHERE `ci_id` = :ci_id
              AND `ecosystem` IS NOT NULL
              AND `ecosystem` <> ''
            ORDER BY LOWER(`ecosystem`) ASC
        ");
        $stmt->execute([':ci_id' => $ciId]);
        $ecos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) {
            $val = trim((string) $e);
            if ($val !== '') {
                $ecos[] = $val;
            }
        }
        return $ecos;
    }

    /**
     * Entfernt sämtliche Komponenten eines bestimmten SBOM-Dokuments an einem CI (F-108).
     */
    public function deleteByDocument(int $ciId, string $sourceType, string $documentName): int
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `ci_software_components`
            WHERE `ci_id` = :ci_id
              AND `source_type` = :src
              AND `sbom_document_name` = :doc
        ");
        $stmt->execute([
            ':ci_id' => $ciId,
            ':src'   => $sourceType,
            ':doc'   => $documentName,
        ]);
        return $stmt->rowCount();
    }

    /**
     * Liefert alle eindeutigen PURLs aktiver (nicht stillgelegter) CMDB-CIs ohne 1.500er-Kappung (F-108).
     *
     * @return list<string>
     */
    public function findDistinctPurlsForActiveCis(?int $ciId = null): array
    {
        $sql = "
            SELECT DISTINCT sw.`purl`
            FROM `ci_software_components` sw
            INNER JOIN `configuration_items` ci ON ci.`id` = sw.`ci_id`
            WHERE ci.`status` NOT IN ('decommissioned', 'retired')
              AND sw.`purl` IS NOT NULL
              AND sw.`purl` <> ''
        ";
        $params = [];
        if ($ciId !== null && $ciId > 0) {
            $sql .= ' AND sw.`ci_id` = :ci_id';
            $params[':ci_id'] = $ciId;
        }
        $sql .= ' ORDER BY sw.`purl` ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $purls = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $p) {
            $val = trim((string) $p);
            if ($val !== '') {
                $purls[] = $val;
            }
        }
        return $purls;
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
     * Nutzt gebatchtes ID-Löschen (200er-Chunks), um Multi-DBMS-Parameterlimits (z. B. SQL Server 2.100)
     * bei großen Linux-SBOMs (4.000+ Pakete) zuverlässig einzuhalten (F-108).
     *
     * @param list<int> $retainedIds
     */
    public function pruneStaleSbomComponents(int $ciId, string $sourceType, ?string $docName, array $retainedIds): int
    {
        $sql = "SELECT `id` FROM `ci_software_components` WHERE `ci_id` = :ci_id AND `source_type` = :src";
        $params = [':ci_id' => $ciId, ':src' => $sourceType];

        if ($docName !== null && $docName !== '') {
            $sql .= " AND `sbom_document_name` = :doc";
            $params[':doc'] = $docName;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $existingIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if ($existingIds === []) {
            return 0;
        }

        $retainedLookup = array_fill_keys(array_map('intval', $retainedIds), true);
        $toDelete = [];
        foreach ($existingIds as $eid) {
            if (!isset($retainedLookup[$eid])) {
                $toDelete[] = $eid;
            }
        }
        if ($toDelete === []) {
            return 0;
        }

        $deleted = 0;
        foreach (array_chunk($toDelete, 200) as $chunk) {
            $placeholders = [];
            $delParams = [':ci_id' => $ciId];
            foreach (array_values($chunk) as $i => $did) {
                $k = ':did_' . $i;
                $placeholders[] = $k;
                $delParams[$k] = $did;
            }
            $delStmt = $this->pdo->prepare(
                "DELETE FROM `ci_software_components` WHERE `ci_id` = :ci_id AND `id` IN (" . implode(', ', $placeholders) . ")"
            );
            $delStmt->execute($delParams);
            $deleted += $delStmt->rowCount();
        }
        return $deleted;
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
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
