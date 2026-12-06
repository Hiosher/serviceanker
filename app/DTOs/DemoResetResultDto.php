<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class DemoResetResultDto
{
    public function __construct(
        public string $driver,
        public int $tablesCleared,
        public int $migrationsExecuted,
        public int $storageFilesRemoved,
        public int $usersSeeded,
        public int $durationMs,
        public string $completedAtUtc,
    ) {}

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'driver'                => $this->driver,
            'tables_cleared'        => $this->tablesCleared,
            'migrations_executed'   => $this->migrationsExecuted,
            'storage_files_removed' => $this->storageFilesRemoved,
            'users_seeded'          => $this->usersSeeded,
            'duration_ms'           => $this->durationMs,
            'completed_at_utc'      => $this->completedAtUtc,
        ];
    }
}
