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
}
