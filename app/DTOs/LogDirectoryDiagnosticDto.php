<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class LogDirectoryDiagnosticDto
{
    public function __construct(
        public string $errorLogSetting,
        public bool $pointsInsideStorageLogs,
        public bool $showWarning,
        public string $recommendedDirective,
        public bool $hiddenInDemo = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'error_log_setting'          => $this->errorLogSetting,
            'points_inside_storage_logs' => $this->pointsInsideStorageLogs,
            'show_warning'               => $this->showWarning,
            'recommended_directive'      => $this->recommendedDirective,
            'hidden_in_demo'             => $this->hiddenInDemo,
        ];
    }
}
