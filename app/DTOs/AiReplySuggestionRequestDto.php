<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AiReplySuggestionRequestDto
{
    public function __construct(
        public int $ticketId,
        public ?string $intentPreset = null,
        public ?string $customNote = null,
    ) {}
}
