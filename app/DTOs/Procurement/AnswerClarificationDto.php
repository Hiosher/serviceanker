<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class AnswerClarificationDto
{
    public function __construct(
        public int $clarificationId,
        public int $actorUserId,
        public string $answer,
        public ?int $procurementId = null,
    ) {}
}
