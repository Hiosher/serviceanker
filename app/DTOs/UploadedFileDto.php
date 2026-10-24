<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UploadedFileDto
{
    public function __construct(
        public string $originalName,
        public string $tmpPath,
        public int $sizeBytes,
        public int $errorCode,
    ) {}

    public function isValidUpload(): bool
    {
        return $this->errorCode === UPLOAD_ERR_OK
            && $this->tmpPath !== ''
            && $this->sizeBytes > 0;
    }

    public function isValid(): bool
    {
        return $this->isValidUpload();
    }

    public function isEmptyUpload(): bool
    {
        return $this->errorCode === UPLOAD_ERR_NO_FILE || $this->originalName === '';
    }

    /**
     * @param array<string, mixed>|self $file
     */
    public static function fromFilesArray(array|self $file): self
    {
        if ($file instanceof self) {
            return $file;
        }

        return new self(
            originalName: (string) ($file['name'] ?? ''),
            tmpPath:      (string) ($file['tmp_name'] ?? ''),
            sizeBytes:    (int) ($file['size'] ?? 0),
            errorCode:    (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE),
        );
    }
}
