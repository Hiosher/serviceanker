<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\ImportExecutionRequestDto;
use App\DTOs\ImportExecutionResultDto;
use App\DTOs\ImportPreviewRequestDto;
use App\DTOs\ImportPreviewResultDto;
use App\DTOs\ImportRowPreviewDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ExportFormat;
use App\Enums\ImportJobStatus;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use App\Models\ImportExportTemplate;
use App\Repositories\AuditLogRepository;
use App\Repositories\ImportExportTemplateRepository;
use App\Repositories\ImportJobRepository;
use App\Services\ImportExport\CsvParser;
use App\Services\ImportExport\DomainImportExportHandlerInterface;
use App\Services\ImportExport\ImportExportRegistry;
use App\Services\ImportExport\JsonParser;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Zweistufige Import-Engine mit Staging-Preview, Revisions-Archivierung und konfigurierbarer Transaktionslogik (F-019).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Stufe 1 (`preview`): Speichert die hochgeladene Datei unter einem kryptografischen Staging-Token zwischen,
 *   wendet Feld-Mappings an und validiert alle Zeilen trocken ohne Datenbankänderung.
 * - Stufe 2 (`execute`): Archiviert die Quelldatei samt SHA-256-Prüfsumme revisionssicher und führt den Import
 *   entweder strikt atomar (`ImportTransactionMode::ROLLBACK_ON_ERROR`) oder fehlertolerant zeilenweise
 *   (`ImportTransactionMode::SKIP_ERRORS`, inkl. Generierung einer herunterladbaren Fehler-CSV) aus.
 */
final class ImportService
{
    private string $storageBasePath;

    public function __construct(
        private PDO $pdo,
        private ImportExportTemplateRepository $templateRepository,
        private ImportJobRepository $jobRepository,
        private AuditLogRepository $auditLogRepository,
        private ImportExportRegistry $registry,
        private ClockInterface $clock,
        private CsvParser $csvParser,
        private JsonParser $jsonParser,
        ?string $storageBasePath = null
    ) {
        $this->storageBasePath = $storageBasePath ?? dirname(__DIR__, 2) . '/storage/imports';
        $this->ensureDirectories();
    }

    // =========================================================================
    // 1. VERZEICHNISINITIALISIERUNG & STAGING-VORSCHAU (DRY-RUN)
    // =========================================================================

    private function ensureDirectories(): void
    {
        $dirs = [
            $this->storageBasePath,
            $this->storageBasePath . '/staging',
            $this->storageBasePath . '/archive',
            $this->storageBasePath . '/errors',
        ];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
        }
    }

    public function preview(ImportPreviewRequestDto $dto): ImportPreviewResultDto
    {
        $template = $this->templateRepository->findById($dto->templateId);
        if ($template === null) {
            throw new InvalidArgumentException("Vorlage mit ID #{$dto->templateId} wurde nicht gefunden.");
        }
        // SA-L03: Vorlagentyp strikt auf IMPORT prüfen
        if ($template->type !== \App\Enums\ImportExportType::IMPORT) {
            throw new InvalidArgumentException('Die gewählte Vorlage ist keine Import-Vorlage.');
        }

        if (!file_exists($dto->uploadedTmpPath) || !is_readable($dto->uploadedTmpPath)) {
            throw new RuntimeException("Die hochgeladene Datei konnte nicht gelesen werden.");
        }

        $fileSize = (int) (@filesize($dto->uploadedTmpPath) ?: 0);
        if ($fileSize <= 0 || $fileSize > 25 * 1024 * 1024) {
            throw new InvalidArgumentException('Import-Datei ist leer oder überschreitet das Limit von 25 MB.');
        }

        // Abgelaufene Staging-Artefakte (> 2 Stunden) bereinigen
        $stagingDir = $this->storageBasePath . '/staging';
        $cutoff = time() - 7200;
        foreach (glob($stagingDir . '/*') ?: [] as $staleFile) {
            if (is_file($staleFile) && (@filemtime($staleFile) ?: 0) < $cutoff) {
                @unlink($staleFile);
            }
        }

        // Staging-Token erzeugen & Datei ins Staging-Verzeichnis kopieren
        $stagingToken = bin2hex(random_bytes(16));
        $ext = strtolower(pathinfo($dto->originalFilename, PATHINFO_EXTENSION));
        if ($ext !== 'csv' && $ext !== 'json') {
            $ext = $template->format->fileExtension();
        }

        $stagingFile = $stagingDir . '/' . $stagingToken . '.' . $ext;
        if (!copy($dto->uploadedTmpPath, $stagingFile)) {
            throw new RuntimeException("Konnte Datei nicht im Staging-Verzeichnis zwischenspeichern.");
        }
        @chmod($stagingFile, 0640);

        // Metadaten für Token sichern
        $metaFile = $stagingDir . '/' . $stagingToken . '.meta.json';
        file_put_contents($metaFile, json_encode([
            'template_id'       => $template->id,
            'original_filename' => $dto->originalFilename,
            'extension'         => $ext,
            'user_id'           => $dto->userId,
            'created_at'        => $this->clock->now()->format('Y-m-d H:i:s'),
        ], JSON_THROW_ON_ERROR));
        @chmod($metaFile, 0640);

        // Datei parsen (SA-M18: bei Parse-/Validierungsfehler Staging-Artefakte sofort aufräumen)
        try {
            $parsed = $this->parseFile($stagingFile, $template->format);
        } catch (Throwable $e) {
            @unlink($stagingFile);
            @unlink($metaFile);
            throw $e;
        }
        $headers = $parsed['headers'];
        $rawRows = $parsed['rows'];
        if (count($rawRows) > 25000) {
            @unlink($stagingFile);
            @unlink($metaFile);
            throw new InvalidArgumentException('Die Import-Datei überschreitet das Zeilenlimit von 25.000 Datensätzen.');
        }

        $handler = $this->registry->getHandler($template->domain);
        $this->configureHandlerActorContext($handler, $dto->userId);

        $samplePreviews = [];
        $insertCount = 0;
        $updateCount = 0;
        $skipCount = 0;
        $errorCount = 0;

        foreach ($rawRows as $index => $row) {
            $rowNumber = $index + 1;
            $mappedData = $this->applyFieldMappings($row, $template->fieldMappings);

            $valResult = $handler->validateRow(
                $template->entityType,
                $mappedData,
                $template->matchingKey,
                $dto->mode
            );

            if (!$valResult->isValid) {
                $errorCount++;
                $action = 'error';
            } elseif ($valResult->action === 'update') {
                $updateCount++;
                $action = 'update';
            } elseif ($valResult->action === 'skip') {
                $skipCount++;
                $action = 'skip';
            } else {
                $insertCount++;
                $action = 'insert';
            }

            // Bis zu 50 reguläre Beispielzeilen sowie zusätzlich bis zu 50 fehlerhafte Zeilen jenseits von Zeile 50 anzeigen (F-092)
            $shouldIncludeInPreview = ($rowNumber <= 50) || ($action === 'error' && $errorCount <= 50);
            if ($shouldIncludeInPreview) {
                $identifierVal = null;
                if ($template->matchingKey !== null && isset($mappedData[$template->matchingKey])) {
                    $identifierVal = (string) $mappedData[$template->matchingKey];
                }

                $samplePreviews[] = new ImportRowPreviewDto(
                    rowNumber: $rowNumber,
                    action: $action,
                    identifierValue: $identifierVal,
                    mappedData: $mappedData,
                    errors: $valResult->errors
                );
            }
        }

        $totalRows = count($rawRows);
        $canExecute = false;

        if ($totalRows > 0) {
            if ($dto->transactionMode === ImportTransactionMode::ROLLBACK_ON_ERROR) {
                $canExecute = ($errorCount === 0);
            } else {
                // SKIP_ERRORS
                $canExecute = (($insertCount + $updateCount) > 0);
            }
        }

        return new ImportPreviewResultDto(
            stagingToken: $stagingToken,
            templateId: $template->id,
            templateName: $template->name,
            domain: $template->domain->value,
            entityType: $template->entityType,
            filename: $dto->originalFilename,
            totalRows: $totalRows,
            insertCount: $insertCount,
            updateCount: $updateCount,
            skipCount: $skipCount,
            errorCount: $errorCount,
            sampleRows: $samplePreviews,
            fileHeaders: $headers,
            canExecute: $canExecute,
            mode: $dto->mode,
            transactionMode: $dto->transactionMode
        );
    }

    // =========================================================================
    // 2. IMPORT-AUSFÜHRUNG (STRIKT ATOMAR VS. BEST-EFFORT)
    // =========================================================================

    public function execute(ImportExecutionRequestDto $dto): ImportExecutionResultDto
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $dto->stagingToken)) {
            throw new RuntimeException("Ungültiger Import-Token.");
        }

        $metaFile = $this->storageBasePath . '/staging/' . $dto->stagingToken . '.meta.json';
        $metaLockFile = $metaFile . '.lock';
        // SA-M18: Atomares rename() auf .lock verhindert paralleles Replay desselben staging_token
        if (!file_exists($metaFile) || !@rename($metaFile, $metaLockFile)) {
            throw new RuntimeException("Ungültiger, bereits verwendeter oder abgelaufener Import-Token.");
        }

        $meta = json_decode((string) file_get_contents($metaLockFile), true);
        if (!is_array($meta)) {
            @unlink($metaLockFile);
            throw new RuntimeException("Ungültige Metadaten für Import-Token.");
        }
        if ((int) ($meta['user_id'] ?? 0) !== $dto->userId || (int) ($meta['template_id'] ?? 0) !== $dto->templateId) {
            // Unberechtigter Fremdzugriff darf Token des Besitzers nicht zerstören -> Lock zurückbenennen
            @rename($metaLockFile, $metaFile);
            throw new RuntimeException("Dieser Import-Token ist nicht für deinen Benutzer oder diese Vorlage autorisiert.");
        }

        $ext = strtolower((string) ($meta['extension'] ?? 'csv'));
        if (!in_array($ext, ['csv', 'json'], true)) {
            @unlink($metaLockFile);
            throw new RuntimeException("Ungültige Dateierweiterung im Import-Token.");
        }
        $originalFilename = (string) ($meta['original_filename'] ?? 'import.' . $ext);

        $stagingFile = $this->storageBasePath . '/staging/' . $dto->stagingToken . '.' . $ext;
        if (!file_exists($stagingFile)) {
            @unlink($metaLockFile);
            throw new RuntimeException("Quelldatei für Token nicht mehr vorhanden.");
        }

        try {
            $template = $this->templateRepository->findById($dto->templateId);
            if ($template === null) {
                throw new InvalidArgumentException("Vorlage mit ID #{$dto->templateId} wurde nicht gefunden.");
            }
            // SA-L03: Vorlagentyp strikt auf IMPORT prüfen
            if ($template->type !== \App\Enums\ImportExportType::IMPORT) {
                throw new InvalidArgumentException('Die gewählte Vorlage ist keine Import-Vorlage.');
            }

            $fileHash = hash_file('sha256', $stagingFile);

            // Dauerhaftes Archivverzeichnis (SA-M18: strikt .csv/.json-Endung + 0640)
            $year = $this->clock->now()->format('Y');
            $archiveDir = $this->storageBasePath . '/archive/' . $year;
            if (!is_dir($archiveDir)) {
                @mkdir($archiveDir, 0750, true);
            }
            $baseNameClean = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($originalFilename, PATHINFO_FILENAME)) ?: 'import';
            $baseNameClean = substr($baseNameClean, 0, 80);
            $archiveFilename = bin2hex(random_bytes(8)) . '_' . $baseNameClean . '.' . $ext;
            $archivePath = $archiveDir . '/' . $archiveFilename;
            $relativeArchive = 'archive/' . $year . '/' . $archiveFilename;

            copy($stagingFile, $archivePath);
            @chmod($archivePath, 0640);

            $parsed = $this->parseFile($stagingFile, $template->format);
            $rawRows = $parsed['rows'];
            $totalRows = count($rawRows);

            $handler = $this->registry->getHandler($template->domain);
            $this->configureHandlerActorContext($handler, $dto->userId);

            // Job initial in DB registrieren
            $jobId = $this->jobRepository->insert([
                'template_id'       => $template->id,
                'domain'            => $template->domain->value,
                'entity_type'       => $template->entityType,
                'mode'              => $dto->mode->value,
                'transaction_mode'  => $dto->transactionMode->value,
                'status'            => ImportJobStatus::RUNNING->value,
                'source_filename'   => $originalFilename,
                'stored_filepath'   => $relativeArchive,
                'file_hash_sha256'  => $fileHash,
                'total_rows'        => $totalRows,
                'inserted_rows'     => 0,
                'updated_rows'      => 0,
                'skipped_rows'      => 0,
                'failed_rows'       => 0,
                'error_summary'     => null,
                'error_filepath'    => null,
                'user_id'           => $dto->userId,
                'created_at'        => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);

            if ($dto->transactionMode === ImportTransactionMode::ROLLBACK_ON_ERROR) {
                return $this->executeStrictAtomic($jobId, $template, $handler, $rawRows, $dto, $originalFilename, $fileHash);
            }

            return $this->executeBestEffort($jobId, $template, $handler, $rawRows, $dto, $originalFilename, $fileHash);
        } finally {
            @unlink($metaLockFile);
            @unlink($metaFile);
            @unlink($stagingFile);
        }
    }

    /**
     * Überträgt die fachliche Berechtigungsprüfung des ausführenden Benutzers an den IRM-Handler (SA-H08).
     */
    private function configureHandlerActorContext(DomainImportExportHandlerInterface $handler, int $actorUserId): void
    {
        if (!($handler instanceof \App\Services\ImportExport\IrmImportExportHandler)) {
            return;
        }

        $handler->setCanManageTechnicalProvisioning($this->canUserManageIrmTechnicalProvisioning($actorUserId));
        $handler->setCanManageInternalServiceAnker($this->isUserSystemAdmin($actorUserId));
    }

    private function isUserSystemAdmin(int $actorUserId): bool
    {
        if ($actorUserId <= 0) {
            return false;
        }

        if (\App\Core\Session::has('user_id') && (int) \App\Core\Session::get('user_id', 0) === $actorUserId) {
            return (string) \App\Core\Session::get('role_slug', 'requester') === 'admin';
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT u.`is_active`, u.`is_anonymized`, r.`slug` AS `role_slug`
                FROM `users` u
                INNER JOIN `roles` r ON r.`id` = u.`role_id`
                WHERE u.`id` = :uid
                LIMIT 1
            ");
            if ($stmt === false) {
                return false;
            }
            $stmt->execute([':uid' => $actorUserId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row)
                && (bool) ($row['is_active'] ?? false)
                && !(bool) ($row['is_anonymized'] ?? false)
                && (string) ($row['role_slug'] ?? '') === 'admin';
        } catch (Throwable) {
            return false;
        }
    }

    private function canUserManageIrmTechnicalProvisioning(int $actorUserId): bool
    {
        if ($actorUserId <= 0) {
            return false;
        }

        if (\App\Core\Session::has('user_id') && (int) \App\Core\Session::get('user_id', 0) === $actorUserId) {
            return (string) \App\Core\Session::get('role_slug', 'requester') === 'admin'
                || \App\Core\Session::hasPermission('irm.admin')
                || \App\Core\Session::hasPermission('irm.entitlements.manage');
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT u.`is_active`, u.`is_anonymized`, u.`role_id`, r.`slug` AS `role_slug`
                FROM `users` u
                INNER JOIN `roles` r ON r.`id` = u.`role_id`
                WHERE u.`id` = :uid
                LIMIT 1
            ");
            if ($stmt === false) {
                return false;
            }
            $stmt->execute([':uid' => $actorUserId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !(bool) ($row['is_active'] ?? false) || (bool) ($row['is_anonymized'] ?? false)) {
                return false;
            }
            if ((string) ($row['role_slug'] ?? '') === 'admin') {
                return true;
            }
            $permStmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `role_permissions` rp
                INNER JOIN `permissions` p ON p.`id` = rp.`permission_id`
                WHERE rp.`role_id` = :rid
                  AND p.`slug` IN ('irm.admin', 'irm.entitlements.manage')
            ");
            if ($permStmt === false) {
                return false;
            }
            $permStmt->execute([':rid' => (int) $row['role_id']]);
            return ((int) $permStmt->fetchColumn()) > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param list<array<string, mixed>> $rawRows
     */
    private function executeStrictAtomic(
        int $jobId,
        ImportExportTemplate $template,
        DomainImportExportHandlerInterface $handler,
        array $rawRows,
        ImportExecutionRequestDto $dto,
        string $originalFilename,
        string $fileHash
    ): ImportExecutionResultDto {
        $this->pdo->beginTransaction();

        $inserted = 0;
        $updated = 0;
        $skipped = 0;

        $touchedCmdbIds = [];
        try {
            foreach ($rawRows as $index => $row) {
                $rowNumber = $index + 1;
                $mappedData = $this->applyFieldMappings($row, $template->fieldMappings);

                $val = $handler->validateRow(
                    $template->entityType,
                    $mappedData,
                    $template->matchingKey,
                    $dto->mode
                );

                if (!$val->isValid) {
                    throw new RuntimeException("Zeile {$rowNumber}: " . implode('; ', $val->errors));
                }

                if ($val->action === 'update' && $val->existingId !== null) {
                    $handler->executeUpdate($template->entityType, $val->existingId, $val->normalizedData, $dto->userId);
                    $updated++;
                    if ($template->domain === \App\Enums\ImportExportDomain::CMDB) {
                        $touchedCmdbIds[] = $val->existingId;
                    }
                } elseif ($val->action === 'skip') {
                    $skipped++;
                } else {
                    $newId = $handler->executeInsert($template->entityType, $val->normalizedData, $dto->userId);
                    $inserted++;
                    if ($template->domain === \App\Enums\ImportExportDomain::CMDB && $newId > 0) {
                        $touchedCmdbIds[] = $newId;
                    }
                }
            }

            // Job als erfolgreich aktualisieren
            $this->jobRepository->update($jobId, [
                'status'        => ImportJobStatus::COMPLETED->value,
                'inserted_rows' => $inserted,
                'updated_rows'  => $updated,
                'skipped_rows'  => $skipped,
                'failed_rows'   => 0,
                'completed_at'  => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);

            // Revisionssicherer AuditLog-Eintrag für den Gesamtlauf
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $dto->userId,
                    entityType: 'import_job',
                    entityId: $jobId,
                    action: 'import_completed',
                    oldValues: null,
                    newValues: [
                        'template'   => $template->name,
                        'domain'     => $template->domain->value,
                        'file'       => $originalFilename,
                        'sha256'     => $fileHash,
                        'mode'       => $dto->mode->value,
                        'tx_mode'    => $dto->transactionMode->value,
                        'inserted'   => $inserted,
                        'updated'    => $updated,
                        'skipped'    => $skipped,
                    ]
                ),
                $this->clock->now()
            );

            $this->pdo->commit();

            if ($touchedCmdbIds !== []) {
                $this->reEvaluateCmdbPoliciesSafely($touchedCmdbIds);
            }

            return new ImportExecutionResultDto(
                jobId: $jobId,
                status: ImportJobStatus::COMPLETED,
                totalRows: count($rawRows),
                insertedCount: $inserted,
                updatedCount: $updated,
                skippedCount: $skipped,
                failedCount: 0,
                errorDownloadUrl: null,
                message: "Import erfolgreich abgeschlossen ({$inserted} neu, {$updated} aktualisiert)."
            );
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            $this->jobRepository->update($jobId, [
                'status'        => ImportJobStatus::ROLLED_BACK->value,
                'failed_rows'   => count($rawRows),
                'error_summary' => ['error' => $e->getMessage()],
                'completed_at'  => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);

            return new ImportExecutionResultDto(
                jobId: $jobId,
                status: ImportJobStatus::ROLLED_BACK,
                totalRows: count($rawRows),
                insertedCount: 0,
                updatedCount: 0,
                skippedCount: 0,
                failedCount: count($rawRows),
                errorDownloadUrl: null,
                message: "Import abgebrochen und vollständig zurückgerollt: " . $e->getMessage()
            );
        }
    }

    /**
     * @param list<array<string, mixed>> $rawRows
     */
    private function executeBestEffort(
        int $jobId,
        ImportExportTemplate $template,
        DomainImportExportHandlerInterface $handler,
        array $rawRows,
        ImportExecutionRequestDto $dto,
        string $originalFilename,
        string $fileHash
    ): ImportExecutionResultDto {
        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;
        $failedRowsData = [];
        $touchedCmdbIds = [];

        foreach ($rawRows as $index => $row) {
            $rowNumber = $index + 1;
            $mappedData = $this->applyFieldMappings($row, $template->fieldMappings);

            $val = $handler->validateRow(
                $template->entityType,
                $mappedData,
                $template->matchingKey,
                $dto->mode
            );

            if (!$val->isValid) {
                $failed++;
                $failedRowsData[] = [
                    'row'    => $rowNumber,
                    'errors' => implode('; ', $val->errors),
                    'data'   => $row,
                ];
                continue;
            }

            $this->pdo->beginTransaction();
            try {
                if ($val->action === 'update' && $val->existingId !== null) {
                    $handler->executeUpdate($template->entityType, $val->existingId, $val->normalizedData, $dto->userId);
                    $updated++;
                    if ($template->domain === \App\Enums\ImportExportDomain::CMDB) {
                        $touchedCmdbIds[] = $val->existingId;
                    }
                } elseif ($val->action === 'skip') {
                    $skipped++;
                } else {
                    $newId = $handler->executeInsert($template->entityType, $val->normalizedData, $dto->userId);
                    $inserted++;
                    if ($template->domain === \App\Enums\ImportExportDomain::CMDB && $newId > 0) {
                        $touchedCmdbIds[] = $newId;
                    }
                }
                $this->pdo->commit();
            } catch (Throwable $e) {
                $this->pdo->rollBack();
                $failed++;
                $failedRowsData[] = [
                    'row'    => $rowNumber,
                    'errors' => 'DB-Fehler: ' . $e->getMessage(),
                    'data'   => $row,
                ];
            }
        }

        // Fehler-CSV generieren, falls Zeilen fehlgeschlagen sind
        $errorFileRelative = null;
        if (!empty($failedRowsData)) {
            $errorFilename = "errors_job_{$jobId}.csv";
            $errorFullPath = $this->storageBasePath . '/errors/' . $errorFilename;
            $errorFileRelative = 'errors/' . $errorFilename;

            $fp = fopen($errorFullPath, 'wb');
            if ($fp !== false) {
                // BOM für Excel
                fwrite($fp, pack('H*', 'EFBBBF'));
                $firstRowDataKeys = !empty($failedRowsData[0]['data']) ? array_keys($failedRowsData[0]['data']) : [];
                fputcsv($fp, \App\Core\CsvSafetyHelper::sanitizeRow(array_merge(['Zeile', 'Fehlermeldung'], $firstRowDataKeys)), ';', '"', '');

                foreach ($failedRowsData as $item) {
                    $line = [$item['row'], $item['errors']];
                    foreach ($firstRowDataKeys as $k) {
                        $line[] = $item['data'][$k] ?? '';
                    }
                    fputcsv($fp, \App\Core\CsvSafetyHelper::sanitizeRow($line), ';', '"', '');
                }
                fclose($fp);
            }
        }

        $finalStatus = ($inserted > 0 || $updated > 0) ? ImportJobStatus::COMPLETED : ImportJobStatus::FAILED;

        $this->jobRepository->update($jobId, [
            'status'         => $finalStatus->value,
            'inserted_rows'  => $inserted,
            'updated_rows'   => $updated,
            'skipped_rows'   => $skipped,
            'failed_rows'    => $failed,
            'error_summary'  => ['failed_count' => $failed, 'sample_errors' => array_slice($failedRowsData, 0, 10)],
            'error_filepath' => $errorFileRelative,
            'completed_at'   => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);

        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType: 'import_job',
                entityId: $jobId,
                action: 'import_completed',
                oldValues: null,
                newValues: [
                    'template'       => $template->name,
                    'domain'         => $template->domain->value,
                    'file'           => $originalFilename,
                    'sha256'         => $fileHash,
                    'mode'           => $dto->mode->value,
                    'tx_mode'        => $dto->transactionMode->value,
                    'inserted'       => $inserted,
                    'updated'        => $updated,
                    'skipped'        => $skipped,
                    'failed'         => $failed,
                    'error_filepath' => $errorFileRelative,
                ]
            ),
            $this->clock->now()
        );

        if ($touchedCmdbIds !== []) {
            $this->reEvaluateCmdbPoliciesSafely($touchedCmdbIds);
        }

        $errorUrl = $errorFileRelative !== null ? "/data/history/{$jobId}/errors" : null;

        return new ImportExecutionResultDto(
            jobId: $jobId,
            status: $finalStatus,
            totalRows: count($rawRows),
            insertedCount: $inserted,
            updatedCount: $updated,
            skippedCount: $skipped,
            failedCount: $failed,
            errorDownloadUrl: $errorUrl,
            message: "Import abgeschlossen: {$inserted} neu, {$updated} aktualisiert, {$failed} Fehler."
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param list<\App\DTOs\FieldMappingItemDto> $mappings
     * @return array<string, mixed>
     */
    private function applyFieldMappings(array $row, array $mappings): array
    {
        $mapped = [];

        foreach ($mappings as $mapping) {
            $sourceCol = $mapping->sourceColumn;
            $targetField = $mapping->targetField;

            $val = null;
            if (array_key_exists($sourceCol, $row) && trim((string) $row[$sourceCol]) !== '') {
                $val = trim((string) $row[$sourceCol]);
            } elseif ($mapping->defaultValue !== null && trim($mapping->defaultValue) !== '') {
                $val = trim($mapping->defaultValue);
            }

            $mapped[$targetField] = $val;
        }

        return $mapped;
    }

    /**
     * @return array{headers: list<string>, rows: list<array<string, mixed>>}
     */
    private function parseFile(string $filePath, ExportFormat $format): array
    {
        if ($format === ExportFormat::JSON) {
            return $this->jsonParser->parseFile($filePath);
        }

        return $this->csvParser->parseFile($filePath);
    }

    /**
     * @param list<int> $ciIds
     */
    private function reEvaluateCmdbPoliciesSafely(array $ciIds): void
    {
        try {
            $policyService = new CiPolicyEvaluationService(
                policyRepository: new \App\Repositories\CiPolicyRepository($this->pdo),
                cmdbRepository:   new \App\Repositories\CmdbRepository($this->pdo),
                auditLogger:      $this->auditLogRepository,
                pdo:              $this->pdo,
                clock:            $this->clock,
            );
            $policyService->evaluateCisByIds($ciIds);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne CMDB-Policy-Tabellen
        }
    }
}
