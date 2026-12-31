<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\UploadedFileDto;
use App\Exceptions\ValidationException;
use App\Models\TicketAttachment;
use App\Repositories\TicketRepository;
use finfo;
use RuntimeException;

/**
 * Kapselt das sichere Dateianhang-Management gemäß Architekturregel 8:
 * - Magic-Byte MIME-Prüfung via finfo_file()
 * - Ablage außerhalb des public/-Webroots unter storage/attachments/ mit UUID-Dateinamen
 * - SHA-256 Integritäts-Hash für Revisionssicherheit
 */
class AttachmentService
{
    private const MAX_FILE_SIZE_BYTES = 10_485_760; // 10 MB

    /**
     * Erlaubte MIME-Types (anhand tatsächlicher Magic-Bytes geprüft) -> Dateiendung
     */
    private const ALLOWED_MIME_TYPES = [
        'application/pdf'  => 'pdf',
        'image/png'        => 'png',
        'image/jpeg'       => 'jpg',
        'image/webp'       => 'webp',
        'text/plain'       => 'txt',
        'text/csv'         => 'csv',
        'application/json' => 'json',
        'application/zip'  => 'zip',
    ];

    private string $storageDir;

    public function __construct(
        private TicketRepository $ticketRepository,
        private ClockInterface $clock,
        ?string $storageDir = null,
    ) {
        $this->storageDir = $storageDir ?? (dirname(__DIR__, 2) . '/storage/attachments');
    }

    /**
     * Validiert eine hochgeladene Datei anhand ihrer Magic-Bytes, speichert sie unter einer UUID
     * außerhalb des Webroots und legt den Datenbankeintrag an.
     * WICHTIG: Wird innerhalb einer bestehenden Service-Transaktion aufgerufen.
     */
    public function storeUploadedAttachment(
        int $ticketId,
        ?int $commentId,
        int $uploadedByUserId,
        UploadedFileDto $file,
        bool $isInternal,
    ): TicketAttachment {
        if ($file->errorCode !== UPLOAD_ERR_OK) {
            throw new ValidationException('Fehler beim Datei-Upload (Fehlercode: ' . $file->errorCode . ').');
        }

        if ($file->sizeBytes <= 0 || $file->sizeBytes > self::MAX_FILE_SIZE_BYTES) {
            throw new ValidationException('Die Datei darf nicht leer sein und maximal 10 MB groß sein.');
        }

        if (!is_file($file->tmpPath) || !is_readable($file->tmpPath)) {
            throw new ValidationException('Temporäre Upload-Datei konnte nicht gelesen werden.');
        }

        // Magic-Byte-Prüfung mit finfo (Architekturregel 8)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($file->tmpPath);

        if (!is_string($detectedMime) || !isset(self::ALLOWED_MIME_TYPES[$detectedMime])) {
            throw new ValidationException(
                sprintf(
                    "Nicht erlaubter Dateityp ('%s'). Erlaubt sind: PDF, PNG, JPG, WEBP, TXT, CSV, JSON, ZIP.",
                    is_string($detectedMime) ? $detectedMime : 'unbekannt'
                )
            );
        }

        $extension = self::ALLOWED_MIME_TYPES[$detectedMime];
        $uuidFilename = $this->generateUuidV4() . '.' . $extension;

        if (!is_dir($this->storageDir) && !mkdir($this->storageDir, 0750, true) && !is_dir($this->storageDir)) {
            throw new RuntimeException('Verzeichnis für Dateianhänge konnte nicht erstellt werden.');
        }

        $destinationPath = rtrim($this->storageDir, '/') . '/' . $uuidFilename;
        $sha256Hash = hash_file('sha256', $file->tmpPath);
        if ($sha256Hash === false) {
            throw new RuntimeException('SHA-256 Hash der Datei konnte nicht berechnet werden.');
        }

        // Unterstützt sowohl HTTP-Uploads (move_uploaded_file) als auch CLI/Tests (copy)
        $moved = is_uploaded_file($file->tmpPath)
            ? move_uploaded_file($file->tmpPath, $destinationPath)
            : copy($file->tmpPath, $destinationPath);

        if (!$moved) {
            throw new RuntimeException('Dateianhang konnte nicht im sicheren Speicher abgelegt werden.');
        }

        chmod($destinationPath, 0640);

        $sanitizedOriginalName = $this->sanitizeOriginalFilename($file->originalName, $extension);

        $attachmentId = $this->ticketRepository->insertAttachment(
            ticketId:           $ticketId,
            commentId:          $commentId,
            uploadedByUserId:   $uploadedByUserId,
            originalFilename:   $sanitizedOriginalName,
            storedUuidFilename: $uuidFilename,
            mimeType:           $detectedMime,
            sizeBytes:          $file->sizeBytes,
            sha256Hash:         $sha256Hash,
            isInternal:         $isInternal,
            nowUtc:             $this->clock->now(),
        );

        $created = $this->ticketRepository->findAttachmentById($attachmentId);
        if ($created === null) {
            throw new RuntimeException('Gespeicherter Dateianhang konnte nicht geladen werden.');
        }

        return $created;
    }

    /**
     * Speichert einen Dateianhang aus Rohdaten (z. B. aus Microsoft Graph E-Mail-Ingest)
     * mit Magic-Byte-Prüfung und Ablage außerhalb von public/.
     */
    public function storeRawAttachment(
        int $ticketId,
        ?int $commentId,
        int $uploadedByUserId,
        string $originalFilename,
        string $contentBytes,
        bool $isInternal = false,
    ): ?TicketAttachment {
        $sizeBytes = strlen($contentBytes);
        if ($sizeBytes <= 0 || $sizeBytes > self::MAX_FILE_SIZE_BYTES) {
            return null;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->buffer($contentBytes);

        if (!is_string($detectedMime) || !isset(self::ALLOWED_MIME_TYPES[$detectedMime])) {
            return null;
        }

        $extension = self::ALLOWED_MIME_TYPES[$detectedMime];
        $uuidFilename = $this->generateUuidV4() . '.' . $extension;

        if (!is_dir($this->storageDir) && !mkdir($this->storageDir, 0750, true) && !is_dir($this->storageDir)) {
            throw new RuntimeException('Verzeichnis für Dateianhänge konnte nicht erstellt werden.');
        }

        $destinationPath = rtrim($this->storageDir, '/') . '/' . $uuidFilename;
        if (file_put_contents($destinationPath, $contentBytes) === false) {
            throw new RuntimeException('Dateianhang konnte nicht im sicheren Speicher abgelegt werden.');
        }

        chmod($destinationPath, 0640);
        $sha256Hash = hash('sha256', $contentBytes);
        $sanitizedOriginalName = $this->sanitizeOriginalFilename($originalFilename, $extension);

        $attachmentId = $this->ticketRepository->insertAttachment(
            ticketId:           $ticketId,
            commentId:          $commentId,
            uploadedByUserId:   $uploadedByUserId,
            originalFilename:   $sanitizedOriginalName,
            storedUuidFilename: $uuidFilename,
            mimeType:           $detectedMime,
            sizeBytes:          $sizeBytes,
            sha256Hash:         $sha256Hash,
            isInternal:         $isInternal,
            nowUtc:             $this->clock->now(),
        );

        return $this->ticketRepository->findAttachmentById($attachmentId);
    }

    /**
     * Gibt den absoluten Dateipfad außerhalb von public/ zurück (inkl. Path-Traversal-Schutz).
     */
    public function resolveAbsoluteFilePath(TicketAttachment $attachment): string
    {
        $safeUuidFile = basename($attachment->storedUuidFilename);
        if ($safeUuidFile === '' || $safeUuidFile === '.' || $safeUuidFile === '..' || str_contains($safeUuidFile, "\0")) {
            throw new RuntimeException('Ungültiger Dateiname für Anhang.');
        }

        $baseReal = realpath($this->storageDir);
        $candidate = rtrim($this->storageDir, '/') . '/' . $safeUuidFile;
        if ($baseReal === false) {
            return $candidate;
        }

        $candidateReal = realpath($candidate);
        if ($candidateReal !== false) {
            $prefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if (!str_starts_with($candidateReal, $prefix)) {
                throw new RuntimeException('Dateipfad außerhalb des zulässigen Anhang-Speicherverzeichnisses.');
            }
            return $candidateReal;
        }

        return rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeUuidFile;
    }

    public function deletePhysicalFile(string $storedUuidFilename): void
    {
        $safeBase = basename(str_replace(["\0", '\\', '/'], '', $storedUuidFilename));
        if ($safeBase === '' || $safeBase === '.' || $safeBase === '..') {
            return;
        }
        $candidate = rtrim($this->storageDir, '/\\') . DIRECTORY_SEPARATOR . $safeBase;
        if (is_link($candidate) || !is_file($candidate)) {
            return;
        }
        $baseReal = realpath($this->storageDir);
        $fileReal = realpath($candidate);
        if ($baseReal === false || $fileReal === false) {
            return;
        }
        if (!str_starts_with($fileReal, rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return;
        }
        @unlink($fileReal);
    }

    private function generateUuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function sanitizeOriginalFilename(string $rawName, string $fallbackExt): string
    {
        $base = trim(basename($rawName));
        $base = preg_replace('/[^\w.\- äöüÄÖÜß]/u', '_', $base) ?? '';
        $base = substr($base, 0, 200);

        if ($base === '' || $base === '.' || $base === '..') {
            return 'anhang.' . $fallbackExt;
        }

        return $base;
    }
}
