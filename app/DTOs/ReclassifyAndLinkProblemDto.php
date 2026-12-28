<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ReclassifyAndLinkProblemDto
{
    /**
     * @param 'create'|'link' $mode
     */
    public function __construct(
        public ReclassifyTicketDto $reclassify,
        public string $mode = 'create',
        public ?string $problemReference = null,
    ) {}
}
