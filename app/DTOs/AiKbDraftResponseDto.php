<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AiKbDraftResponseDto
{
    public function __construct(
        public bool $success,
        public string $title = '',
        public string $category = 'Allgemein',
        public string $markdownContent = '',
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
            'success'         => $this->success,
            'title'           => $this->title,
            'category'        => $this->category,
            'markdownContent' => $this->markdownContent,
            'modelUsed'       => $this->modelUsed,
            'durationMs'      => $this->durationMs,
            'error'           => $this->error,
        ];
    }
}
