<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\Contract\UploadContractAttachmentDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ContractDocumentCategory;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ContractAttachment;
use App\Repositories\AuditLogRepository;
use App\Repositories\ContractAttachmentRepository;
use App\Repositories\ContractRepository;
use finfo;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für kategorisierte Vertragsdokumente (F-110).
 *
 * Verantwortlichkeiten & Sicherheits-Invarianten (security_guidelines.md #5):
 * - Strikte Extension- und Magic-Byte-Allowlist (`finfo`) sowie 20-MB-Größenlimit vor dem Disk-Write.
 * - Ablage außerhalb von `public/` unter `storage/contract_attachments/` (`0750`/`0640`) mit
 *   kryptografisch zufälligen Dateinamen und SHA-256-Integritätshash.
 * - Download-Prüfung mit `realpath()`-Containment gegen Path-Traversal und Cross-Contract-IDOR.
 * - Atomares Audit-Logging bei Upload/Löschung, sichere Dateibereinigung nach Commit sowie
 *   sofortige Neubewertung offener Contract-Health-Policies.
 */
class ContractAttachmentService
{
    public const MAX_FILE_SIZE_BYTES = 20_971_520; // 20 MB

    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = [
        'pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif',
        'txt', 'csv', 'md', 'json', 'zip',
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'odt', 'ods', 'odp', 'rtf',
    ];

    /** @var array<string, string> */
    private const ALLOWED_MIME_TO_EXT = [
        'application/pdf'                                                           => 'pdf',
        'image/png'                                                                 => 'png',
        'image/jpeg'                                                                => 'jpg',
        'image/webp'                                                                => 'webp',
        'image/gif'                                                                 => 'gif',
        'text/plain'                                                                => 'txt',
        'text/csv'                                                                  => 'csv',
        'text/markdown'                                                             => 'md',
        'application/json'                                                          => 'json',
        'application/zip'                                                           => 'zip',
        'application/msword'                                                        => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => 'docx',
        'application/vnd.ms-excel'                                                  => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => 'xlsx',
        'application/vnd.ms-powerpoint'                                             => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.oasis.opendocument.text'                                   => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet'                            => 'ods',
        'application/vnd.oasis.opendocument.presentation'                           => 'odp',
        'application/rtf'                                                           => 'rtf',
        'text/rtf'                                                                  => 'rtf',
    ];

    private PDO $pdo;
    private ContractRepository $contractRepository;
    private ContractAttachmentRepository $attachmentRepository;
    private AuditLogRepository $auditLogRepository;
    private ClockInterface $clock;
    private string $storageBaseDir;
    private ?ContractPolicyEvaluationService $policyService;

    public function __construct(
        ?PDO $pdo = null,
        ?ContractRepository $contractRepository = null,
        ?ContractAttachmentRepository $attachmentRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ClockInterface $clock = null,
        ?string $storageBaseDir = null,
        ?ContractPolicyEvaluationService $policyService = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo                  = $resolvedPdo ?? new PDO('sqlite::memory:');
        $this->contractRepository   = $contractRepository ?? new ContractRepository($this->pdo);
        $this->attachmentRepository = $attachmentRepository ?? new ContractAttachmentRepository($this->pdo);
        $this->auditLogRepository   = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->clock                = $clock ?? new SystemClock();
        $this->storageBaseDir       = $storageBaseDir ?? (dirname(__DIR__, 2) . '/storage/contract_attachments');
        $this->policyService        = $policyService;
    }

    public function getStorageBaseDir(): string
    {
        return $this->storageBaseDir;
    }

    /**
     * @return list<ContractAttachment>
     */
    public function getAttachmentsForContract(int $contractId): array
    {
        return $this->attachmentRepository->findByContractId($contractId);
    }

    public function uploadAttachment(
        UploadContractAttachmentDto $dto,
        ?string $ip = null,
        ?string $ua = null,
    ): ContractAttachment {
        $contract = $this->contractRepository->findById($dto->contractId);
        if ($contract === null) {
            throw new NotFoundException(Translator::trans('cmdb.messages.contract_not_found'));
        }

        if ($dto->uploadedByUserId <= 0) {
            throw new ValidationException(Translator::trans('cmdb.contracts.attachments.error_auth_required'));
        }

        if ($dto->errorCode !== UPLOAD_ERR_OK) {
            throw new ValidationException(Translator::trans('cmdb.contracts.attachments.error_upload_failed'));
        }

        if (!is_file($dto->tmpFilePath) || !is_readable($dto->tmpFilePath)) {
            throw new ValidationException(Translator::trans('cmdb.contracts.attachments.error_file_unreadable'));
        }

        $actualSize = (int) (@filesize($dto->tmpFilePath) ?: 0);
        if ($actualSize <= 0 || $actualSize > self::MAX_FILE_SIZE_BYTES) {
            throw new ValidationException(Translator::trans('cmdb.contracts.attachments.error_file_size'));
        }

        [$detectedMime, $safeExt] = $this->validateMimeAndExtension($dto->tmpFilePath, $dto->originalFilename, $dto->mimeType);
        $sanitizedOriginalName = $this->sanitizeOriginalFilename($dto->originalFilename, $safeExt);
        $description = $dto->description !== null ? trim($dto->description) : null;
        if ($description === '') {
            $description = null;
        } elseif ($description !== null) {
            $len = function_exists('mb_strlen') ? mb_strlen($description) : strlen($description);
            if ($len > 255) {
                $description = function_exists('mb_substr') ? mb_substr($description, 0, 255) : substr($description, 0, 255);
            }
        }

        $this->ensureStorageDirectoryExists();
        $storedFilename = sprintf('ctr_%d_%s.%s', $contract->id, bin2hex(random_bytes(8)), $safeExt);
        $destinationPath = rtrim($this->storageBaseDir, '/') . '/' . $storedFilename;

        $sha256Hash = hash_file('sha256', $dto->tmpFilePath);
        if ($sha256Hash === false) {
            throw new RuntimeException('SHA-256 Hash der Datei konnte nicht berechnet werden.');
        }

        $moved = is_uploaded_file($dto->tmpFilePath)
            ? move_uploaded_file($dto->tmpFilePath, $destinationPath)
            : copy($dto->tmpFilePath, $destinationPath);

        if (!$moved) {
            throw new RuntimeException('Vertragsdokument konnte nicht im sicheren Speicher abgelegt werden.');
        }
        @chmod($destinationPath, 0640);

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $attachmentId = $this->attachmentRepository->insert(
                contractId:       $contract->id,
                uploadedByUserId: $dto->uploadedByUserId,
                documentCategory: $dto->documentCategory,
                description:      $description,
                originalFilename: $sanitizedOriginalName,
                storedFilename:   $storedFilename,
                mimeType:         $detectedMime,
                fileSizeBytes:    $actualSize,
                sha256Hash:       $sha256Hash,
                createdAt:        $this->clock->now(),
            );

            $created = $this->attachmentRepository->findById($attachmentId);
            if ($created === null) {
                throw new RuntimeException('Gespeichertes Vertragsdokument konnte nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->uploadedByUserId,
                entityType:  'contract',
                entityId:    $contract->id,
                action:      'contract_attachment_uploaded',
                oldValues:   null,
                newValues:   [
                    'attachment_id'     => $created->id,
                    'document_category' => $created->documentCategory->value,
                    'original_filename' => $created->originalFilename,
                    'file_size_bytes'   => $created->fileSizeBytes,
                    'sha256_hash'       => $created->sha256Hash,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            @unlink($destinationPath);
            throw $e;
        }

        $this->reEvaluatePoliciesSafely($contract->id);

        return $created;
    }

    /**
     * Übernimmt ein bestehendes Beschaffungsdokument physisch als Vertragsanhang (F-110).
     * Läuft innerhalb einer bestehenden Transaktion von AppProcurementService.
     */
    public function copyFromProcurementAttachment(
        int $contractId,
        int $actorUserId,
        string $sourcePath,
        string $originalFilename,
        string $mimeType,
        ContractDocumentCategory $category,
        ?string $description = null,
        ?string $allowedSourceBaseDir = null,
    ): ?ContractAttachment {
        if ($contractId <= 0 || $actorUserId <= 0 || trim($sourcePath) === '' || is_link($sourcePath)) {
            return null;
        }

        $realSource = realpath($sourcePath);
        if ($realSource === false || !is_file($realSource) || !is_readable($realSource)) {
            return null;
        }

        // SA-AUD-L07: Quellpfad strikt auf das zulässige Quell-Storage-Verzeichnis beschränken (Schutz vor Pfad-Missbrauch)
        $baseToCheck = ($allowedSourceBaseDir !== null && trim($allowedSourceBaseDir) !== '')
            ? $allowedSourceBaseDir
            : dirname($this->storageBaseDir);
        $realBase = realpath($baseToCheck);
        if ($realBase === false || !str_starts_with($realSource, rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $actualSize = (int) (@filesize($realSource) ?: 0);
        if ($actualSize <= 0 || $actualSize > self::MAX_FILE_SIZE_BYTES) {
            return null;
        }

        try {
            [$detectedMime, $safeExt] = $this->validateMimeAndExtension($realSource, $originalFilename, $mimeType);
        } catch (ValidationException) {
            return null;
        }

        $this->ensureStorageDirectoryExists();
        $storedFilename = sprintf('ctr_%d_%s.%s', $contractId, bin2hex(random_bytes(8)), $safeExt);
        $destinationPath = rtrim($this->storageBaseDir, '/') . '/' . $storedFilename;

        if (!@copy($realSource, $destinationPath)) {
            return null;
        }
        @chmod($destinationPath, 0640);

        $sha256Hash = hash_file('sha256', $destinationPath);
        if ($sha256Hash === false) {
            @unlink($destinationPath);
            return null;
        }

        $sanitizedName = $this->sanitizeOriginalFilename($originalFilename, $safeExt);
        $cleanDesc = null;
        if ($description !== null && trim($description) !== '') {
            $trimmedDesc = trim($description);
            $cleanDesc = function_exists('mb_substr') ? mb_substr($trimmedDesc, 0, 255) : substr($trimmedDesc, 0, 255);
        }

        try {
            $attachmentId = $this->attachmentRepository->insert(
                contractId:       $contractId,
                uploadedByUserId: $actorUserId,
                documentCategory: $category,
                description:      $cleanDesc,
                originalFilename: $sanitizedName,
                storedFilename:   $storedFilename,
                mimeType:         $detectedMime,
                fileSizeBytes:    $actualSize,
                sha256Hash:       $sha256Hash,
                createdAt:        $this->clock->now(),
            );

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract',
                entityId:    $contractId,
                action:      'contract_attachment_copied_from_procurement',
                oldValues:   null,
                newValues:   [
                    'attachment_id'     => $attachmentId,
                    'document_category' => $category->value,
                    'original_filename' => $sanitizedName,
                    'sha256_hash'       => $sha256Hash,
                ],
            ));

            return $this->attachmentRepository->findById($attachmentId);
        } catch (Throwable) {
            @unlink($destinationPath);
            return null;
        }
    }

    public function deleteAttachment(
        int $contractId,
        int $attachmentId,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null,
    ): void {
        $attachment = $this->attachmentRepository->findById($attachmentId);
        if ($attachment === null || $attachment->contractId !== $contractId) {
            throw new NotFoundException(Translator::trans('cmdb.contracts.attachments.error_not_found'));
        }

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->attachmentRepository->delete($attachment->id);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract',
                entityId:    $contractId,
                action:      'contract_attachment_deleted',
                oldValues:   [
                    'attachment_id'     => $attachment->id,
                    'document_category' => $attachment->documentCategory->value,
                    'original_filename' => $attachment->originalFilename,
                    'sha256_hash'       => $attachment->sha256Hash,
                ],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Physische Datei erst nach erfolgreichem Commit entfernen
        $this->deletePhysicalFile($attachment->storedFilename);
        $this->reEvaluatePoliciesSafely($contractId);
    }

    /**
     * Validiert Zugehörigkeit und `realpath()`-Containment für sicheren Download.
     *
     * @return array{attachment: ContractAttachment, absolutePath: string}
     */
    public function resolveDownloadFile(int $contractId, int $attachmentId): array
    {
        $attachment = $this->attachmentRepository->findById($attachmentId);
        if ($attachment === null || $attachment->contractId !== $contractId) {
            throw new NotFoundException(Translator::trans('cmdb.contracts.attachments.error_not_found'));
        }

        $safeBasename = basename($attachment->storedFilename);
        $realBase = realpath($this->storageBaseDir);
        if ($realBase === false || !is_dir($realBase)) {
            throw new NotFoundException(Translator::trans('cmdb.contracts.attachments.error_not_found'));
        }

        $candidatePath = $realBase . DIRECTORY_SEPARATOR . $safeBasename;
        $realFile = realpath($candidatePath);

        if (
            $realFile === false
            || !is_file($realFile)
            || !is_readable($realFile)
            || !str_starts_with($realFile, $realBase . DIRECTORY_SEPARATOR)
        ) {
            throw new NotFoundException(Translator::trans('cmdb.contracts.attachments.error_not_found'));
        }

        return [
            'attachment'   => $attachment,
            'absolutePath' => $realFile,
        ];
    }

    /**
     * @param list<string> $storedFilenames
     */
    public function deletePhysicalFiles(array $storedFilenames): void
    {
        foreach ($storedFilenames as $filename) {
            $this->deletePhysicalFile($filename);
        }
    }

    public function deletePhysicalFile(string $storedFilename): void
    {
        $safeBasename = basename($storedFilename);
        if ($safeBasename === '' || $safeBasename === '.' || $safeBasename === '..') {
            return;
        }

        $realBase = realpath($this->storageBaseDir);
        if ($realBase === false) {
            return;
        }

        $realFile = realpath($realBase . DIRECTORY_SEPARATOR . $safeBasename);
        if ($realFile !== false && is_file($realFile) && str_starts_with($realFile, $realBase . DIRECTORY_SEPARATOR)) {
            @unlink($realFile);
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function validateMimeAndExtension(string $tmpFilePath, string $originalFilename, string $clientMime): array
    {
        $rawExt = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
        if ($rawExt === '' || !in_array($rawExt, self::ALLOWED_EXTENSIONS, true)) {
            throw new ValidationException(
                Translator::trans('cmdb.contracts.attachments.error_extension_forbidden', ['ext' => $rawExt !== '' ? $rawExt : '?'])
            );
        }

        // SA-AUD-L07: Strikter Fail-Closed-Magic-Byte-Check via ext-fileinfo (kein Fallback auf Client-MIME)
        if (!class_exists(finfo::class)) {
            throw new RuntimeException('PHP-Erweiterung ext-fileinfo ist für die sichere Datei-Prüfung erforderlich.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $probe = $finfo->file($tmpFilePath);
        if (!is_string($probe) || trim($probe) === '') {
            throw new ValidationException(
                Translator::trans('cmdb.contracts.attachments.error_mime_forbidden', ['mime' => 'unknown'])
            );
        }
        $detectedMime = strtolower(trim($probe));

        if (!isset(self::ALLOWED_MIME_TO_EXT[$detectedMime])) {
            throw new ValidationException(
                Translator::trans('cmdb.contracts.attachments.error_mime_forbidden', ['mime' => $detectedMime !== '' ? $detectedMime : 'unknown'])
            );
        }

        $safeExt = self::ALLOWED_MIME_TO_EXT[$detectedMime];
        if ($safeExt === 'zip' && in_array($rawExt, ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'], true)) {
            $safeExt = $rawExt;
        } elseif ($safeExt === 'txt' && in_array($rawExt, ['csv', 'json', 'md'], true)) {
            $safeExt = $rawExt;
        }

        return [$detectedMime, $safeExt];
    }

    private function ensureStorageDirectoryExists(): void
    {
        if (!is_dir($this->storageBaseDir) && !@mkdir($this->storageBaseDir, 0750, true) && !is_dir($this->storageBaseDir)) {
            throw new RuntimeException('Verzeichnis für Vertragsdokumente konnte nicht erstellt werden.');
        }
    }

    private function sanitizeOriginalFilename(string $rawName, string $fallbackExt): string
    {
        $base = trim(basename($rawName));
        $base = preg_replace('/[^\w.\- äöüÄÖÜß]/u', '_', $base) ?? '';
        $base = substr($base, 0, 200);

        if ($base === '' || $base === '.' || $base === '..') {
            return 'vertrag.' . $fallbackExt;
        }

        return $base;
    }

    private function reEvaluatePoliciesSafely(int $contractId): void
    {
        try {
            $service = $this->policyService ?? new ContractPolicyEvaluationService(
                pdo:                  $this->pdo,
                contractRepository:   $this->contractRepository,
                attachmentRepository: $this->attachmentRepository,
                auditLogRepository:   $this->auditLogRepository,
                clock:                $this->clock,
            );
            $service->evaluateContractById($contractId);
        } catch (Throwable) {
            // Best-Effort bei noch nicht migrierten Test-Umgebungen
        }
    }
}
