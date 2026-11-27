<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class ChangeAttachment
{
    public function __construct(
        public int $id,
        public int $changeId,
        public int $uploadedByUserId,
        public string $uploadedByUserName,
        public string $originalFilename,
        public string $storedFilename,
        public string $mimeType,
        public int $fileSizeBytes,
        public string $sha256Hash,
        public DateTimeImmutable $createdAt,
    ) {}
}
