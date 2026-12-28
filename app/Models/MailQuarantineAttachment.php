<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class MailQuarantineAttachment
{
    public function __construct(
        public int $id,
        public int $ingestLogId,
        public string $originalFilename,
        public string $storageFilename,
        public string $mimeType,
        public int $fileSizeBytes,
        public string $sha256Hash,
        public bool $isPurged,
        public DateTimeImmutable $createdAt,
    ) {}
}
