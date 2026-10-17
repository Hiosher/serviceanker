<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class GdprAnonymizationResultDto
{
    /**
     * @param list<string> $logMessages
     */
    public function __construct(
        public int $usersAnonymized,
        public int $ticketsScrubbed,
        public int $commentsScrubbed,
        public int $attachmentsDeleted,
        public bool $success,
        public array $logMessages,
    ) {}
}
