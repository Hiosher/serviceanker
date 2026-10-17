<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class TicketAttachment
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public ?int $commentId,
        public int $uploadedByUserId,
        public string $uploaderName,
        public string $originalFilename,
        public string $storedUuidFilename,
        public string $mimeType,
        public int $sizeBytes,
        public string $sha256Hash,
        public bool $isInternal,
        public DateTimeImmutable $createdAt,
    ) {}

    public function formattedSize(): string
    {
        if ($this->sizeBytes >= 1048576) {
            return number_format($this->sizeBytes / 1048576, 2, ',', '.') . ' MB';
        }
        if ($this->sizeBytes >= 1024) {
            return number_format($this->sizeBytes / 1024, 1, ',', '.') . ' KB';
        }
        return $this->sizeBytes . ' Bytes';
    }
}
