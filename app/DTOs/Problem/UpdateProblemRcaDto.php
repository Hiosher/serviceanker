<?php
declare(strict_types=1);

namespace App\DTOs\Problem;

use App\Enums\Priority;
use App\Enums\ProblemStatus;

final readonly class UpdateProblemRcaDto
{
    /**
     * @param list<string>|null $fiveWhys
     */
    public function __construct(
        public int $problemId,
        public ?string $title = null,
        public ?string $description = null,
        public ?ProblemStatus $status = null,
        public ?Priority $priority = null,
        public ?int $assignedUserId = null,
        public ?string $rootCause = null,
        public ?array $fiveWhys = null,
        public ?string $workaround = null,
        public ?string $resolution = null,
    ) {}
}
