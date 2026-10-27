<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AiReplySuggestionResponseDto
{
    public function __construct(
        public bool $success,
        public string $suggestedText,
        public string $modelUsed = 'none',
        public int $durationMs = 0,
        public ?string $error = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'success'       => $this->success,
            'suggestedText' => $this->suggestedText,
            'modelUsed'     => $this->modelUsed,
            'durationMs'    => $this->durationMs,
            'error'         => $this->error,
        ];
    }
}
