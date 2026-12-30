<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class LogFileInfoDto
{
    public function __construct(
        public string $name,
        public string $baseName,
        public bool $isArchive,
        public bool $isCompressed,
        public ?int $archiveGeneration,
        public int $sizeBytes,
        public string $sizeHuman,
        public string $modifiedAtUtc,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name'               => $this->name,
            'base_name'          => $this->baseName,
            'is_archive'         => $this->isArchive,
            'is_compressed'      => $this->isCompressed,
            'archive_generation' => $this->archiveGeneration,
            'size_bytes'         => $this->sizeBytes,
            'size_human'         => $this->sizeHuman,
            'modified_at_utc'    => $this->modifiedAtUtc,
        ];
    }
}
