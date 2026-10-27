<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Priority;
use App\Enums\TicketType;

final readonly class AiTriageResponseDto
{
    public function __construct(
        public bool $success,
        public ?TicketType $ticketType = null,
        public ?Priority $priority = null,
        public ?string $suggestedCategory = null,
        public string $reasoning = '',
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
            'success'           => $this->success,
            'ticketType'        => $this->ticketType?->value,
            'ticketTypeLabel'   => $this->ticketType?->label(),
            'priority'          => $this->priority?->value,
            'priorityLabel'     => $this->priority?->label(),
            'suggestedCategory' => $this->suggestedCategory,
            'reasoning'         => $this->reasoning,
            'modelUsed'         => $this->modelUsed,
            'durationMs'        => $this->durationMs,
            'error'             => $this->error,
        ];
    }
}
