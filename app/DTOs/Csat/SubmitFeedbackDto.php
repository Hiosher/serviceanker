<?php
declare(strict_types=1);

namespace App\DTOs\Csat;

/**
 * DTO für die Abgabe einer Kundenbewertung (F-008).
 */
final readonly class SubmitFeedbackDto
{
    public function __construct(
        public string $token,
        public int $rating,
        public ?string $comment = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
